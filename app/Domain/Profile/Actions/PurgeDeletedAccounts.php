<?php

namespace App\Domain\Profile\Actions;

use App\Domain\Profile\Models\IdempotencyKey;
use App\Domain\Profile\Models\OtpChallenge;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileAccount;
use App\Domain\Profile\Models\RefreshToken;
use App\Domain\Profile\Models\UserIdentity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Hard-deletes profile data of accounts whose grace period ended. Only users CREATED by the app
 * (created_via_app) are anonymised; a pre-existing blog/billing user keeps their main-site account. Slug holds stay until `until`.
 */
class PurgeDeletedAccounts
{
    public function handle(): int
    {
        $n = 0;
        ProfileAccount::whereNotNull('deletion_requested_at')->whereNull('purged_at')
            ->where('purge_after', '<=', now())->orderBy('id')->each(function (ProfileAccount $acc) use (&$n) {
                // Apple token not revoked yet: keep the token (and retry the job) for up to 14 extra days.
                if (in_array($acc->apple_revoke_state, ['pending', 'failed'], true) && $acc->purge_after->gt(now()->subDays(14))) {
                    \App\Domain\Profile\Jobs\RevokeAppleTokenJob::dispatch($acc->user_id);

                    return;
                }
                DB::transaction(function () use ($acc) {
                    $uid = $acc->user_id;
                    // M2: files first (paths are read BEFORE the cascade removes the rows), then rows. users is never deleted
                    // (anonymised), so user_id FKs do not cascade: those tables are cleaned by hand below.
                    $profileIds = Profile::withTrashed()->where('user_id', $uid)->pluck('id')->all();
                    $this->deleteFiles($uid, $profileIds);
                    Profile::withTrashed()->where('user_id', $uid)->forceDelete(); // cascades messages, versions, assets, profile ai_jobs/exports
                    DB::table('ai_jobs')->where('user_id', $uid)->delete();
                    DB::table('exports')->where('user_id', $uid)->delete();
                    DB::table('quota_reservations')->where('user_id', $uid)->delete();
                    DB::table('quota_usage')->where('user_id', $uid)->delete(); // quota memory is dropped on purpose (data minimisation)
                    UserIdentity::where('user_id', $uid)->delete();
                    RefreshToken::where('user_id', $uid)->delete();
                    OtpChallenge::where('user_id', $uid)->delete();
                    IdempotencyKey::where('user_id', $uid)->delete();
                    // A blog/billing user who merely tried the app keeps their main-site account.
                    if ($acc->created_via_app && ($user = User::find($uid))) {
                        $user->tokens()->delete();
                        $user->forceFill([
                            'name' => 'Deleted user',
                            'email' => 'deleted-'.$uid.'-'.Str::lower(Str::random(8)).'@deleted.profile.invalid',
                            'password' => Hash::make(Str::random(48)),
                            'avatar' => null, 'bio' => null, 'website' => null, 'twitter' => null, 'linkedin' => null,
                            'oauth_provider' => null, 'oauth_provider_id' => null,
                            'is_active' => false, 'remember_token' => null,
                        ])->save();
                    }
                    $acc->update(['purged_at' => now()]);
                });
                $n++;
            });

        return $n;
    }

    /** @param list<string> $profileIds */
    private function deleteFiles(int $uid, array $profileIds): void
    {
        $disk = Storage::disk(config('profile.storage_disk'));
        $paths = array_merge(
            DB::table('profile_assets')->whereIn('profile_id', $profileIds)->whereNotNull('storage_path')->pluck('storage_path')->all(),
            DB::table('exports')->where(fn ($q) => $q->where('user_id', $uid)->orWhereIn('profile_id', $profileIds))->whereNotNull('file_path')->pluck('file_path')->all(),
        );
        foreach ($paths as $path) {
            $disk->delete($path);
        }
        foreach ($profileIds as $pid) {
            $disk->deleteDirectory("profile-cv/$pid");
            $disk->deleteDirectory("exports/$pid");
        }
    }
}
