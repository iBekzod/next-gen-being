<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Ai\AiProviderException;
use App\Domain\Profile\Ai\ChatInput;
use App\Domain\Profile\Ai\ChatOutput;
use App\Domain\Profile\Ai\ProfileAiProvider;
use App\Domain\Profile\Doc\InvalidProfileDoc;
use App\Domain\Profile\Doc\PatchEngine;
use App\Domain\Profile\Doc\PatchResult;
use App\Domain\Profile\Doc\ProfileDoc;
use App\Domain\Profile\Models\AiJob;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileMessage;
use App\Domain\Profile\Models\QuotaReservation;
use App\Domain\Profile\Pii\Masker;
use App\Domain\Profile\Support\ProfileApiException;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One chat turn (plan 3.2). Order: AI gate -> base_version -> stale cleanup -> [tx: quota reserve, running job
 * (insertOrIgnore = chat_busy), daily call limit] -> mask -> provider (outside any tx) -> patch -> [tx: optimistic
 * UPDATE ... WHERE version, snapshot, 2 messages, reservation committed, job done]. Any failure after the reservation
 * releases the quota and closes the job (finished_at set); messages are written only on success.
 */
class ChatService
{
    public function __construct(
        private readonly ProfileAiProvider $provider,
        private readonly QuotaService $quota,
        private readonly AiGate $gate,
        private readonly AppConfigService $config,
        private readonly PatchEngine $patcher,
        private readonly ChatPresenter $presenter,
        private readonly AiConcurrency $slots,
    ) {
    }

    /** @return array{0:ProfileMessage,1:ProfileMessage,2:Profile,3:list<string>} user msg, assistant msg, fresh profile, pii flags */
    public function send(User $user, Profile $profile, string $text, ?int $baseVersion, string $locale, Request $request): array
    {
        $this->gate->assertEnabled();
        $this->gate->assertNewAccountIp($user, $request);

        // global parallel-AI ceiling: fast 503 ai_busy BEFORE quota is reserved or a job row is written
        $slot = $this->slots->acquire((int) config('profile.ai.chat_deadline_seconds') + 15);
        try {
            return $this->turn($user, $profile, $text, $baseVersion, $locale);
        } finally {
            $slot->release();
        }
    }

    /** @return array{0:ProfileMessage,1:ProfileMessage,2:Profile,3:list<string>} */
    private function turn(User $user, Profile $profile, string $text, ?int $baseVersion, string $locale): array
    {
        $profile->refresh();
        $expected = $baseVersion ?? (int) $profile->version;
        if ($baseVersion !== null && $baseVersion !== (int) $profile->version) {
            throw ProfileApiException::make('version_conflict', 'Profil boshqa joyda o\'zgargan.', 409, null, ['current_version' => (int) $profile->version]);
        }

        // a crashed request must not block the profile forever: close its job (Eloquent where, not interval SQL)
        $stale = (int) config('profile.ai.chat_stale_seconds');
        AiJob::where('profile_id', $profile->id)->where('kind', 'chat')->where('status', 'running')
            ->where('started_at', '<', now()->subSeconds($stale))
            ->update(['status' => 'failed', 'error_code' => 'stale', 'finished_at' => now(), 'updated_at' => now()]);

        $jobId = (string) Str::uuid();
        $model = (string) config('profile.ai.chat_model');
        /** @var QuotaReservation $reservation */
        $reservation = DB::transaction(function () use ($user, $profile, $jobId, $model) {
            // quota first: a rejected quota leaves neither a reservation nor a running job
            $res = $this->quota->reserve($user, 'chat', $jobId, (int) config('profile.ai.reservation_chat_minutes'));
            $inserted = DB::table('ai_jobs')->insertOrIgnore([
                'id' => $jobId, 'profile_id' => $profile->id, 'user_id' => $user->id, 'kind' => 'chat', 'status' => 'running',
                'stage' => 'chat', 'started_at' => now(), 'model' => $model, 'created_at' => now(), 'updated_at' => now(),
            ]); // ON CONFLICT DO NOTHING: the partial unique index answers chat_busy without aborting the PG transaction
            if ($inserted === 0) {
                throw ProfileApiException::make('chat_busy', 'Oldingi xabar hali ishlanmoqda.', 409);
            }
            $this->gate->assertWithinDailyCalls();

            return $res;
        });

        $deadline = now()->addSeconds((int) config('profile.ai.chat_deadline_seconds'));
        $usage = ['in' => 0, 'out' => 0, 'cache' => 0];
        try {
            [$maskedText, $piiFlags] = Masker::mask($text);
            $input = new ChatInput(
                ProfileDoc::normalize($profile->data_json), ProfileDoc::theme($profile->theme_json), $profile->profile_lang,
                $this->history($profile), $maskedText, $locale, $model, $deadline
            );
            [$out, $patch] = $this->obtainPatch($input, $profile, $usage, $maskedText);
        } catch (AiProviderException $e) {
            $this->fail($jobId, $reservation, $e->errorCode, $usage);
            throw ProfileApiException::make($e->errorCode, $e->getMessage(), $e->status);
        } catch (\Throwable $e) {
            $this->fail($jobId, $reservation, 'internal', $usage);
            throw $e;
        }

        try {
            return DB::transaction(function () use ($user, $profile, $expected, $maskedText, $piiFlags, $out, $patch, $jobId, $reservation, $usage) {
                return $this->commit($user, $profile, $expected, $maskedText, $piiFlags, $out, $patch, $jobId, $reservation, $usage);
            });
        } catch (ProfileApiException $e) {
            $this->fail($jobId, $reservation, $e->errorCode, $usage);
            throw $e;
        } catch (\Throwable $e) {
            $this->fail($jobId, $reservation, 'internal', $usage);
            throw $e;
        }
    }

    /** @return array{0:ChatOutput,1:PatchResult} one repair retry when the output breaks the schema */
    private function obtainPatch(ChatInput $input, Profile $profile, array &$usage, string $evidenceText): array
    {
        $doc = ProfileDoc::normalize($profile->data_json);
        $theme = ProfileDoc::theme($profile->theme_json);
        $fix = null;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            if (now()->gte($input->deadline)) {
                throw AiProviderException::timeout();
            }
            $out = $this->provider->chat($fix === null ? $input : $input->withFix($fix));
            $usage['in'] += $out->tokensIn;
            $usage['out'] += $out->tokensOut;
            $usage['cache'] += $out->cacheRead;
            try {
                // AI output is masked too: PII must not reach the database through the model
                [$ops] = Masker::maskDeep($out->ops);
                [$reply] = Masker::maskDeep($out->reply);
                [$sug] = Masker::maskDeep($out->suggestions);
                $out = new ChatOutput(mb_substr((string) $reply, 0, 600), array_slice(array_values(array_filter((array) $sug, 'is_string')), 0, 4), is_array($ops) ? $ops : [], $out->model, $out->tokensIn, $out->tokensOut, $out->cacheRead);

                return [$out, $this->patcher->apply($doc, $theme, $profile->profile_lang, $out->ops, false, $evidenceText, 'chat')];
            } catch (InvalidProfileDoc $e) {
                $fix = $e->getMessage();
            }
        }
        throw AiProviderException::badOutput();
    }

    private function commit(User $user, Profile $profile, int $expected, string $maskedText, array $piiFlags, ChatOutput $out, PatchResult $patch, string $jobId, QuotaReservation $reservation, array $usage): array
    {
        $version = (int) $profile->version;
        $now = now();
        if ($patch->changed()) {
            $newVersion = $expected + 1;
            $updated = DB::table('profiles')->where('id', $profile->id)->where('version', $expected)->update([
                'data_json' => json_encode($patch->doc, JSON_UNESCAPED_UNICODE), 'theme_json' => json_encode($patch->theme),
                'profile_lang' => $patch->lang, 'version' => $newVersion, 'updated_at' => $now,
            ]);
            if ($updated === 0) {
                // lost the race: nothing is written, quota is released by the caller
                $cur = (int) DB::table('profiles')->where('id', $profile->id)->value('version');
                throw ProfileApiException::make('version_conflict', 'Profil boshqa joyda o\'zgargan.', 409, null, ['current_version' => $cur]);
            }
            // snapshot of the state BEFORE the patch (needed for undo) if it is not stored yet, then the new state
            DB::table('profile_versions')->insertOrIgnore([
                'profile_id' => $profile->id, 'version' => $expected, 'schema_version' => (int) $profile->schema_version,
                'data_json' => json_encode(ProfileDoc::normalize($profile->data_json), JSON_UNESCAPED_UNICODE), 'theme_json' => json_encode(ProfileDoc::theme($profile->theme_json)),
                'profile_lang' => $profile->profile_lang, 'reason' => 'manual', 'message_id' => null, 'created_at' => $now,
            ]);
            $version = $newVersion;
        }

        $userMsg = ProfileMessage::create([
            'profile_id' => $profile->id, 'role' => 'user', 'kind' => 'text', 'status' => 'done', 'content' => $maskedText,
            'job_id' => $jobId, 'created_at' => $now,
        ]);
        $asst = ProfileMessage::create([
            'profile_id' => $profile->id, 'role' => 'assistant', 'kind' => 'text', 'status' => 'done', 'content' => $out->reply,
            'suggestions_json' => $out->suggestions, 'changes_json' => $patch->changes, 'patch_json' => $patch->changed() ? $patch->patch : [],
            'version_before' => $patch->changed() ? $expected : null, 'version_after' => $patch->changed() ? $version : null,
            'job_id' => $jobId, 'created_at' => $now->copy()->addMicrosecond(),
        ]);

        if ($patch->changed()) {
            DB::table('profile_versions')->insert([
                'profile_id' => $profile->id, 'version' => $version, 'schema_version' => (int) $profile->schema_version,
                'data_json' => json_encode($patch->doc, JSON_UNESCAPED_UNICODE), 'theme_json' => json_encode($patch->theme),
                'profile_lang' => $patch->lang, 'reason' => 'chat', 'message_id' => $asst->id, 'created_at' => $now,
            ]);
            DB::table('profile_versions')->where('profile_id', $profile->id)->where('version', '<=', $version - 20)->delete(); // keep the last 20
        }

        // job must still be running: if the stale sweep closed it (request took too long) we must not commit
        $done = AiJob::where('id', $jobId)->where('status', 'running')->update([
            'status' => 'done', 'finished_at' => $now, 'tokens_in' => $usage['in'], 'tokens_out' => $usage['out'], 'cache_read' => $usage['cache'],
            'model' => $out->model, 'message_id' => $userMsg->id, 'result_message_id' => $asst->id, 'updated_at' => $now,
        ]);
        if ($done !== 1 || ! $this->quota->commit($reservation)) {
            throw ProfileApiException::make('ai_timeout', 'AI javobi juda kech keldi.', 504);
        }

        return [$userMsg, $asst, Profile::findOrFail($profile->id), $piiFlags];
    }

    private function fail(string $jobId, QuotaReservation $reservation, string $code, array $usage): void
    {
        DB::transaction(function () use ($jobId, $reservation, $code, $usage) {
            AiJob::where('id', $jobId)->whereIn('status', AiJob::ACTIVE)->update([
                'status' => 'failed', 'error_code' => $code, 'finished_at' => now(), 'updated_at' => now(),
                'tokens_in' => $usage['in'], 'tokens_out' => $usage['out'], 'cache_read' => $usage['cache'],
            ]);
            $this->quota->release($reservation);
        });
    }

    /** last N done messages (oldest first), masked and shortened */
    private function history(Profile $profile): array
    {
        $rows = ProfileMessage::where('profile_id', $profile->id)->where('status', 'done')->orderByDesc('created_at')
            ->limit((int) config('profile.ai.history_messages'))->get()->reverse();
        $cap = (int) config('profile.ai.history_chars');

        return $rows->map(fn ($m) => ['role' => $m->role, 'text' => mb_substr(Masker::mask((string) $m->content)[0], 0, $cap)])->values()->all();
    }
}
