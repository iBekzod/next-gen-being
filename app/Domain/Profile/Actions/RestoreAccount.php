<?php

namespace App\Domain\Profile\Actions;

use App\Domain\Profile\Models\Profile;
use App\Domain\Profile\Models\ProfileAccount;
use App\Domain\Profile\Models\SlugReservation;
use App\Domain\Profile\Support\ProfileApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RestoreAccount
{
    public function handle(User $user): ProfileAccount
    {
        return DB::transaction(function () use ($user) {
            $account = ProfileAccount::where('user_id', $user->id)->lockForUpdate()->first();
            if (! $account || ! $account->isPendingDeletion()) {
                throw ProfileApiException::make('not_pending_deletion', 'Hisob o\'chirishga qo\'yilmagan.', 409);
            }
            if ($account->purge_after && $account->purge_after->isPast()) {
                throw ProfileApiException::make('restore_window_closed', 'Qaytarish muddati o\'tgan.', 410);
            }

            // Profiles come back as DRAFT: going public again must be a deliberate action.
            Profile::onlyTrashed()->where('user_id', $user->id)->get()->each(function (Profile $p) {
                $p->restore();
                $p->forceFill(['status' => Profile::DRAFT, 'published_at' => null])->save();
            });
            SlugReservation::where('holder_user_id', $user->id)->where('reason', 'deleted_hold')->delete();
            $account->update(['deletion_requested_at' => null, 'purge_after' => null, 'restored_at' => now()]);

            return $account;
        });
    }
}
