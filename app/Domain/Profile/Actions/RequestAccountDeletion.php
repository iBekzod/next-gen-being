<?php

namespace App\Domain\Profile\Actions;

use App\Domain\Profile\Jobs\RevokeAppleTokenJob;
use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileAccount;
use App\Domain\Profile\Models\SlugReservation;
use App\Domain\Profile\Models\UserIdentity;
use App\Domain\Profile\Services\TokenService;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** DELETE /me: 30-day grace, public pages 404 immediately, slugs held 90 days, Apple token revoked. */
class RequestAccountDeletion
{
    public function __construct(private readonly TokenService $tokens)
    {
    }

    public function handle(User $user): ProfileAccount
    {
        $hasApple = false;
        $account = DB::transaction(function () use ($user, &$hasApple) {
            $account = ProfileAccount::firstOrCreate(['user_id' => $user->id]);
            if ($account->isPendingDeletion()) {
                return $account; // idempotent
            }

            $account->update([
                'deletion_requested_at' => now(),
                'purge_after' => now()->addDays((int) config('profile.account.deletion_grace_days')),
                'restored_at' => null,
            ]);

            $hold = now()->addDays((int) config('profile.account.slug_hold_days'));
            Profile::where('user_id', $user->id)->get()->each(function (Profile $p) use ($user, $hold) {
                // never downgrade an owner/admin reservation into an expiring hold
                $existing = SlugReservation::where('slug', $p->slug)->first();
                if (! $existing || in_array($existing->reason, ['redirect', 'deleted_hold'], true)) {
                    SlugReservation::updateOrCreate(['slug' => $p->slug], [
                        'reason' => 'deleted_hold', 'until' => $hold, 'holder_user_id' => $user->id, 'profile_id' => $p->id,
                    ]);
                }
                $p->delete(); // soft delete: public page 404 right now
            });

            $hasApple = UserIdentity::where('user_id', $user->id)->where('provider', 'apple')->whereNotNull('apple_refresh_token')->exists();
            $account->update(['apple_revoke_state' => $hasApple ? 'pending' : 'skipped']);

            return $account;
        });

        $this->tokens->revokeAllForUser($user, 'account_deleted');
        if ($hasApple) {
            RevokeAppleTokenJob::dispatch($user->id);
        }

        return $account->refresh();
    }
}
