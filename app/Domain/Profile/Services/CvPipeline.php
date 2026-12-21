<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Ai\AiProviderException;
use App\Domain\Profile\Ai\ChatOutput;
use App\Domain\Profile\Ai\CvInput;
use App\Domain\Profile\Ai\ProfileAiProvider;
use App\Domain\Profile\Cv\CvExtractionException;
use App\Domain\Profile\Cv\CvExtractor;
use App\Domain\Profile\Doc\InvalidProfileDoc;
use App\Domain\Profile\Doc\PatchEngine;
use App\Domain\Profile\Doc\ProfileDoc;
use App\Domain\Profile\Models\AiJob;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileMessage;
use App\Domain\Profile\Pii\Masker;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Background half of POST /cv: extract -> mask -> (original deleted) -> AI -> patch -> commit. Nothing in here may throw
 * to the caller (with a sync queue it would 500 the upload request): every failure ends in fail(). CV text is held only in
 * memory and, encrypted, in ai_jobs.input_encrypted until the job ends; it is never logged.
 */
class CvPipeline
{
    public function __construct(
        private readonly ProfileAiProvider $provider,
        private readonly QuotaService $quota,
        private readonly PatchEngine $patcher,
        private readonly AiGate $gate,
    ) {
    }

    public function run(string $jobId, string $locale = 'uz'): void
    {
        // queued -> extracting is atomic: a duplicate delivery of the queue message does nothing
        $claimed = AiJob::where('id', $jobId)->where('status', 'queued')->update(['status' => 'extracting', 'stage' => 'extract', 'started_at' => now(), 'updated_at' => now()]);
        if ($claimed !== 1) {
            return;
        }
        $job = AiJob::findOrFail($jobId);
        $profile = Profile::withTrashed()->find($job->profile_id);
        if (! $profile || $profile->trashed()) {
            $this->fail($job, 'internal');

            return;
        }
        try {
            $text = $this->obtainText($job);
            AiJob::whereKey($job->id)->update(['status' => 'analyzing', 'stage' => 'analyze', 'updated_at' => now()]);
            [$out] = $this->analyze($job, $profile, $text, $locale);
            $this->commit($job, $out, $text);
        } catch (CvExtractionException $e) {
            $this->fail($job, $e->errorCode);
        } catch (AiProviderException $e) {
            $this->fail($job, $e->errorCode);
        } catch (InvalidProfileDoc) {
            $this->fail($job, 'ai_bad_output');
        } catch (\Throwable $e) {
            Log::error('profile cv job failed', ['job' => $job->id, 'exception' => get_class($e)]); // class only: never the message/trace
            $this->fail($job, 'internal');
        }
    }

    /** Text from the pasted-text input or from the stored file; the original is deleted as soon as extraction ends. */
    private function obtainText(AiJob $job): string
    {
        $asset = DB::table('profile_assets')->where('id', $job->id)->first();
        $disk = Storage::disk(config('profile.storage_disk'));
        try {
            if ($asset && $asset->storage_path) {
                DB::table('profile_assets')->where('id', $asset->id)->update(['status' => 'extracting', 'updated_at' => now()]);
                $tmp = tempnam(sys_get_temp_dir(), 'cvx');
                try {
                    $in = $disk->readStream($asset->storage_path);
                    if (! is_resource($in)) {
                        throw new CvExtractionException('file_unreadable');
                    }
                    file_put_contents($tmp, $in);
                    fclose($in);
                    $type = CvExtractor::sniff($tmp) ?? throw new CvExtractionException('file_unreadable');
                    $cfg = array_filter((array) config('profile.cv'), fn ($v, $k) => in_array($k, ['pdftotext', 'pdfinfo', 'tesseract'], true) && $v, ARRAY_FILTER_USE_BOTH);
                    [$text] = (new CvExtractor($cfg))->extract($tmp, $type);
                } finally {
                    @unlink($tmp);
                }
            } else {
                $text = Crypt::decryptString((string) $job->input_encrypted);
            }
        } finally {
            $this->deleteOriginal($asset);
        }
        [$masked, $flags] = Masker::mask($text);
        DB::table('profile_assets')->where('id', $job->id)->update(['status' => 'extracted', 'chars' => mb_strlen($masked), 'pii_flags' => json_encode($flags), 'updated_at' => now()]);
        AiJob::whereKey($job->id)->update(['input_encrypted' => Crypt::encryptString($masked)]);

        return $masked;
    }

    private function deleteOriginal(?object $asset): void
    {
        if ($asset && $asset->storage_path) {
            Storage::disk(config('profile.storage_disk'))->delete($asset->storage_path);
            DB::table('profile_assets')->where('id', $asset->id)->update(['storage_path' => null, 'status' => 'deleted', 'updated_at' => now()]);
        }
    }

    /** @return array{0:ChatOutput} one repair retry; output is masked like chat output */
    private function analyze(AiJob $job, Profile $profile, string $text, string $locale): array
    {
        $doc = ProfileDoc::normalize($profile->data_json);
        $empty = $doc === ProfileDoc::empty();
        $input = new CvInput($doc, ProfileDoc::theme($profile->theme_json), $profile->profile_lang, $text, $empty, $locale, (string) config('profile.ai.cv_model'),
            now()->addSeconds((int) config('profile.ai.cv_deadline_seconds')));
        $fix = null;
        $usage = ['in' => 0, 'out' => 0, 'cache' => 0];
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $out = $this->provider->analyzeCv($fix === null ? $input : $input->withFix($fix));
            $usage['in'] += $out->tokensIn;
            $usage['out'] += $out->tokensOut;
            $usage['cache'] += $out->cacheRead;
            [$ops] = Masker::maskDeep($out->ops);
            [$reply] = Masker::maskDeep($out->reply);
            $out = new ChatOutput(mb_substr((string) $reply, 0, 600), array_slice(array_values(array_filter($out->suggestions, 'is_string')), 0, 4), is_array($ops) ? $ops : [], $out->model, $usage['in'], $usage['out'], $usage['cache']);
            try {
                $this->patcher->apply($doc, ProfileDoc::theme($profile->theme_json), $profile->profile_lang, $out->ops, false, $text, 'cv'); // validate against the analysed doc
                AiJob::whereKey($job->id)->update(['tokens_in' => $usage['in'], 'tokens_out' => $usage['out'], 'cache_read' => $usage['cache'], 'model' => $out->model ?? $input->model]);

                return [$out];
            } catch (InvalidProfileDoc $e) {
                $fix = $e->getMessage();
            }
        }
        AiJob::whereKey($job->id)->update(['tokens_in' => $usage['in'], 'tokens_out' => $usage['out'], 'cache_read' => $usage['cache']]);
        throw AiProviderException::badOutput();
    }

    /** The patch is re-applied to the CURRENT document (another tab may have written during the analysis); 2 tries on a version race. */
    private function commit(AiJob $job, ChatOutput $out, string $text): void
    {
        for ($try = 0; $try < 2; $try++) {
            $ok = DB::transaction(function () use ($job, $out, $text) {
                $p = Profile::findOrFail($job->profile_id);
                $patch = $this->patcher->apply(ProfileDoc::normalize($p->data_json), ProfileDoc::theme($p->theme_json), $p->profile_lang, $out->ops, false, $text, 'cv');
                $now = now();
                $before = (int) $p->version;
                $after = $before;
                if ($patch->changed()) {
                    $after = $before + 1;
                    $n = DB::table('profiles')->where('id', $p->id)->where('version', $before)->update([
                        'data_json' => json_encode($patch->doc, JSON_UNESCAPED_UNICODE), 'theme_json' => json_encode($patch->theme),
                        'profile_lang' => $patch->lang, 'version' => $after, 'updated_at' => $now,
                    ]);
                    if ($n === 0) {
                        return false; // lost a race: retry on the fresh document
                    }
                    DB::table('profile_versions')->insertOrIgnore([
                        'profile_id' => $p->id, 'version' => $before, 'schema_version' => (int) $p->schema_version,
                        'data_json' => json_encode(ProfileDoc::normalize($p->data_json), JSON_UNESCAPED_UNICODE), 'theme_json' => json_encode(ProfileDoc::theme($p->theme_json)),
                        'profile_lang' => $p->profile_lang, 'reason' => 'manual', 'created_at' => $now,
                    ]);
                }
                $asst = ProfileMessage::create([
                    'profile_id' => $p->id, 'role' => 'assistant', 'kind' => 'text', 'status' => 'done', 'content' => $out->reply,
                    'suggestions_json' => $out->suggestions, 'changes_json' => $patch->changes, 'patch_json' => $patch->changed() ? $patch->patch : [],
                    'version_before' => $patch->changed() ? $before : null, 'version_after' => $patch->changed() ? $after : null,
                    'job_id' => $job->id, 'created_at' => $now,
                ]);
                if ($patch->changed()) {
                    DB::table('profile_versions')->insert([
                        'profile_id' => $p->id, 'version' => $after, 'schema_version' => (int) $p->schema_version, 'data_json' => json_encode($patch->doc, JSON_UNESCAPED_UNICODE),
                        'theme_json' => json_encode($patch->theme), 'profile_lang' => $patch->lang, 'reason' => 'cv', 'message_id' => $asst->id, 'created_at' => $now,
                    ]);
                    DB::table('profile_versions')->where('profile_id', $p->id)->where('version', '<=', $after - 20)->delete();
                }
                ProfileMessage::where('id', $job->message_id)->update(['status' => 'done']);
                $done = AiJob::where('id', $job->id)->whereIn('status', AiJob::ACTIVE)->update([
                    'status' => 'done', 'stage' => 'done', 'finished_at' => $now, 'input_encrypted' => null, 'result_message_id' => $asst->id, 'updated_at' => $now,
                ]);
                $res = DB::table('quota_reservations')->where('ai_job_id', $job->id)->value('id');
                if ($done !== 1 || ! $res || ! $this->quota->commit($res)) {
                    throw new \RuntimeException('job was closed while running'); // stale sweep got there first: undo everything
                }

                return true;
            });
            if ($ok) {
                return;
            }
        }
        throw AiProviderException::badOutput(); // two lost races in a row: treat as a failed attempt, quota is refunded
    }

    /** Closes a job that was never handed to a worker (dispatch failed). */
    public function abort(string $jobId, string $code): void
    {
        $job = AiJob::find($jobId);
        if ($job) {
            $this->fail($job, $code);
        }
    }

    private function fail(AiJob $job, string $code): void
    {
        DB::transaction(function () use ($job, $code) {
            AiJob::where('id', $job->id)->whereIn('status', AiJob::ACTIVE)->update([
                'status' => 'failed', 'error_code' => $code, 'stage' => 'failed', 'finished_at' => now(), 'input_encrypted' => null, 'updated_at' => now(),
            ]);
            ProfileMessage::where('id', $job->message_id)->update(['status' => 'failed']);
            $asset = DB::table('profile_assets')->where('id', $job->id)->first();
            $this->deleteOriginal($asset);
            $res = DB::table('quota_reservations')->where('ai_job_id', $job->id)->value('id');
            if ($res) {
                $this->quota->release($res);
            }
        });
    }
}
