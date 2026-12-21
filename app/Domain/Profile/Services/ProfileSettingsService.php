<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Doc\InvalidProfileDoc;
use App\Domain\Profile\Doc\PatchEngine;
use App\Domain\Profile\Doc\ProfileDoc;
use App\Domain\Profile\Jobs\PurgeEdgeCacheJob;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Support\ProfileApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Owner-only writers that are NOT AI: template choice and privacy. Both go through PatchEngine (one validation path)
 * and are versioned like any change (a version row, `reason` template|privacy), but only when something really changed.
 * Publish/unpublish is a status change, not a document change: no version.
 */
class ProfileSettingsService
{
    public function __construct(private readonly PatchEngine $patcher)
    {
    }

    public function setTemplate(Profile $profile, string $template, ?int $baseVersion): Profile
    {
        return $this->design($profile, ['template' => $template], $baseVersion, 'template', false, 'template');
    }

    /** @param array{contact_visibility?:string,index_allowed?:bool} $privacy */
    public function setPrivacy(Profile $profile, array $privacy, ?int $baseVersion): Profile
    {
        return $this->design($profile, ['privacy' => $privacy], $baseVersion, 'privacy', true, 'privacy');
    }

    private function design(Profile $profile, array $value, ?int $baseVersion, string $reason, bool $privileged, string $field): Profile
    {
        $fresh = DB::transaction(function () use ($profile, $value, $baseVersion, $reason, $privileged, $field) {
            $cur = Profile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            if ($baseVersion !== null && $baseVersion !== (int) $cur->version) {
                throw ProfileApiException::make('version_conflict', 'Profil boshqa joyda o\'zgargan.', 409, null, ['current_version' => (int) $cur->version]);
            }
            try {
                $patch = $this->patcher->apply(ProfileDoc::normalize($cur->data_json), ProfileDoc::theme($cur->theme_json), $cur->profile_lang,
                    [['op' => 'set', 'section' => 'design', 'index' => null, 'value' => $value]], $privileged);
            } catch (InvalidProfileDoc $e) {
                throw ValidationException::withMessages([$field => $e->getMessage()]);
            }
            if (! $patch->changed()) {
                return [$cur, false];
            }
            $new = (int) $cur->version + 1;
            $now = now();
            DB::table('profiles')->where('id', $cur->id)->update(['theme_json' => json_encode($patch->theme), 'version' => $new, 'updated_at' => $now]);
            $this->snapshot($cur, $new, $patch->doc, $patch->theme, $reason);
            if ($reason === 'privacy' && $patch->theme['privacy']['contact_visibility'] !== 'public') {
                // PDFs that carry the contacts must stop being downloadable the moment the owner hides them (the sweeper deletes the files)
                DB::table('exports')->where('profile_id', $cur->id)->where('status', 'ready')->where('show_contacts', true)
                    ->update(['expires_at' => $now->copy()->subSecond(), 'updated_at' => $now]);
            }

            return [Profile::findOrFail($cur->id), true];
        });
        [$p, $changed] = $fresh;
        if ($changed) {
            PurgeEdgeCacheJob::forProfile($p->id, $p->slug);
        }

        return $p;
    }

    /** baseline row of the previous state (if missing) + the new state; keeps the last 20 */
    private function snapshot(Profile $cur, int $new, array $doc, array $theme, string $reason): void
    {
        $now = now();
        DB::table('profile_versions')->insertOrIgnore([
            'profile_id' => $cur->id, 'version' => (int) $cur->version, 'schema_version' => (int) $cur->schema_version,
            'data_json' => json_encode(ProfileDoc::normalize($cur->data_json), JSON_UNESCAPED_UNICODE), 'theme_json' => json_encode(ProfileDoc::theme($cur->theme_json)),
            'profile_lang' => $cur->profile_lang, 'reason' => 'manual', 'message_id' => null, 'created_at' => $now,
        ]);
        DB::table('profile_versions')->insert([
            'profile_id' => $cur->id, 'version' => $new, 'schema_version' => (int) $cur->schema_version,
            'data_json' => json_encode($doc, JSON_UNESCAPED_UNICODE), 'theme_json' => json_encode($theme),
            'profile_lang' => $cur->profile_lang, 'reason' => $reason, 'message_id' => null, 'created_at' => $now,
        ]);
        DB::table('profile_versions')->where('profile_id', $cur->id)->where('version', '<=', $new - 20)->delete();
    }

    public function publish(Profile $profile): Profile
    {
        $p = DB::transaction(function () use ($profile) {
            $cur = Profile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            if ($cur->status === Profile::SUSPENDED) {
                throw ProfileApiException::make('profile_suspended', 'Profil to\'xtatilgan.', 403);
            }
            if ($cur->status === Profile::PUBLISHED) {
                return [$cur, false];
            }
            if (trim((string) (ProfileDoc::normalize($cur->data_json)['name'] ?? '')) === '') {
                throw ProfileApiException::make('not_publishable', 'Avval ismingizni kiriting.', 422, 'data.name');
            }
            DB::table('profiles')->where('id', $cur->id)->update(['status' => Profile::PUBLISHED, 'published_at' => now(), 'updated_at' => now()]);

            return [Profile::findOrFail($cur->id), true];
        });
        if ($p[1]) {
            PurgeEdgeCacheJob::forProfile($p[0]->id, $p[0]->slug);
        }

        return $p[0];
    }

    public function unpublish(Profile $profile): Profile
    {
        $p = DB::transaction(function () use ($profile) {
            $cur = Profile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            if ($cur->status !== Profile::PUBLISHED) {
                return [$cur, false];
            }
            DB::table('profiles')->where('id', $cur->id)->update(['status' => Profile::DRAFT, 'updated_at' => now()]);

            return [Profile::findOrFail($cur->id), true];
        });
        if ($p[1]) {
            PurgeEdgeCacheJob::forProfile($p[0]->id, $p[0]->slug);
        }

        return $p[0];
    }
}
