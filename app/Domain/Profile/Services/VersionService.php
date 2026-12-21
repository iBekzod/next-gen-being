<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Doc\ProfileDoc;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Support\ProfileApiException;
use Illuminate\Support\Facades\DB;

/** Version list (last 20 snapshots) and restore (a snapshot becomes a NEW version; history is never rewritten). */
class VersionService
{
    public function list(Profile $profile): array
    {
        $rows = DB::table('profile_versions')->where('profile_id', $profile->id)->orderByDesc('version')->limit(20)->get();
        $changes = DB::table('profile_messages')->whereIn('id', $rows->pluck('message_id')->filter()->all())->pluck('changes_json', 'id');

        return $rows->map(function ($r) use ($profile, $changes) {
            $c = json_decode((string) ($changes[$r->message_id] ?? '[]'), true) ?: [];
            $summary = $c ? implode(', ', array_slice(array_map(fn ($x) => $x['section'].': '.$x['detail'], $c), 0, 3)) : null;

            return [
                'version' => (int) $r->version, 'reason' => $r->reason, 'created_at' => \Illuminate\Support\Carbon::parse($r->created_at)->toIso8601String(),
                'message_id' => $r->message_id, 'summary' => $summary, 'current' => (int) $r->version === (int) $profile->version,
            ];
        })->all();
    }

    /** @throws ProfileApiException 404 unknown version, 409 already_current */
    public function restore(Profile $profile, int $version): Profile
    {
        $fresh = DB::transaction(function () use ($profile, $version) {
            $cur = Profile::whereKey($profile->id)->lockForUpdate()->firstOrFail();
            if ((int) $cur->version === $version) {
                throw ProfileApiException::make('already_current', 'Bu versiya allaqachon joriy.', 409);
            }
            $snap = DB::table('profile_versions')->where('profile_id', $cur->id)->where('version', $version)->first();
            if (! $snap) {
                throw ProfileApiException::make('not_found', 'Versiya topilmadi.', 404);
            }
            $new = (int) $cur->version + 1;
            // privacy is NOT restored: an old snapshot must never re-publish contacts the owner hid since (templates plan 1.3)
            $theme = json_encode(self::withCurrentPrivacy($snap->theme_json, $cur->theme_json));
            DB::table('profiles')->where('id', $cur->id)->update([
                'data_json' => $snap->data_json, 'theme_json' => $theme, 'profile_lang' => $snap->profile_lang, 'version' => $new, 'updated_at' => now(),
            ]);
            // the pre-restore state is stored too (so restore itself can be reverted), unless it already has a row
            DB::table('profile_versions')->insertOrIgnore([
                'profile_id' => $cur->id, 'version' => (int) $cur->version, 'schema_version' => (int) $cur->schema_version,
                'data_json' => json_encode(ProfileDoc::normalize($cur->data_json), JSON_UNESCAPED_UNICODE), 'theme_json' => json_encode(ProfileDoc::theme($cur->theme_json)),
                'profile_lang' => $cur->profile_lang, 'reason' => 'manual', 'created_at' => now(),
            ]);
            DB::table('profile_versions')->insert([
                'profile_id' => $cur->id, 'version' => $new, 'schema_version' => (int) $snap->schema_version, 'data_json' => $snap->data_json,
                'theme_json' => $theme, 'profile_lang' => $snap->profile_lang, 'reason' => 'restore', 'created_at' => now(),
            ]);
            DB::table('profile_versions')->where('profile_id', $cur->id)->where('version', '<=', $new - 20)->delete();

            return Profile::findOrFail($cur->id);
        });
        \App\Domain\Profile\Jobs\PurgeEdgeCacheJob::forProfile($fresh->id, $fresh->slug);

        return $fresh;
    }

    /** The snapshot's theme with the privacy of the CURRENT profile (restore and undo). @param string|array|null $snapTheme */
    public static function withCurrentPrivacy(mixed $snapTheme, mixed $currentTheme): array
    {
        $dec = fn ($v) => is_string($v) ? (json_decode($v, true) ?: []) : (is_array($v) ? $v : []);
        $theme = ProfileDoc::theme($dec($snapTheme));
        $theme['privacy'] = ProfileDoc::theme($dec($currentTheme))['privacy'];

        return $theme;
    }
}
