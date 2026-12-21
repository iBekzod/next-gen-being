<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileMessage;
use App\Domain\Profile\Support\ProfileApiException;
use Illuminate\Support\Facades\DB;

/** Undo of the LAST patch only: restores the snapshot of `version_before` as a NEW version. Costs no quota. */
class UndoService
{
    public function undo(Profile $profile, ProfileMessage $msg): ProfileMessage
    {
        $out = DB::transaction(function () use ($profile, $msg) {
            $stale = fn () => ProfileApiException::make('undo_stale', 'Bu o\'zgarishni endi qaytarib bo\'lmaydi.', 409);
            if ($msg->role !== 'assistant' || $msg->version_after === null || $msg->undone_at !== null) {
                throw $stale();
            }
            $snap = DB::table('profile_versions')->where('profile_id', $profile->id)->where('version', $msg->version_before)->first();
            if (! $snap) {
                throw $stale();
            }
            $new = (int) $msg->version_after + 1;
            // privacy stays CURRENT (the snapshot may predate a privacy change); the row is read under lock so it cannot move under us
            $cur = DB::table('profiles')->where('id', $profile->id)->lockForUpdate()->first();
            $theme = json_encode(VersionService::withCurrentPrivacy($snap->theme_json, $cur?->theme_json));
            // atomic: only while nothing else was written after this patch
            $ok = DB::table('profiles')->where('id', $profile->id)->where('version', $msg->version_after)->update([
                'data_json' => $snap->data_json, 'theme_json' => $theme, 'profile_lang' => $snap->profile_lang,
                'version' => $new, 'updated_at' => now(),
            ]);
            if ($ok !== 1) {
                throw $stale();
            }
            DB::table('profile_versions')->insert([
                'profile_id' => $profile->id, 'version' => $new, 'schema_version' => (int) $snap->schema_version,
                'data_json' => $snap->data_json, 'theme_json' => $theme, 'profile_lang' => $snap->profile_lang,
                'reason' => 'undo', 'message_id' => $msg->id, 'created_at' => now(),
            ]);
            DB::table('profile_versions')->where('profile_id', $profile->id)->where('version', '<=', $new - 20)->delete();
            $msg->forceFill(['undone_at' => now()])->save();

            return $msg->refresh();
        });
        \App\Domain\Profile\Jobs\PurgeEdgeCacheJob::forProfile($profile->id, $profile->slug);

        return $out;
    }
}
