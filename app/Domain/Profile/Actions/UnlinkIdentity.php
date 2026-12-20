<?php

namespace App\Domain\Profile\Actions;

use App\Domain\Profile\Models\UserIdentity;
use App\Domain\Profile\Support\ProfileApiException;
use Illuminate\Support\Facades\DB;

class UnlinkIdentity
{
    /** Caller must already have authorised $identity (UserIdentityPolicy). */
    public function handle(UserIdentity $identity): void
    {
        DB::transaction(function () use ($identity) {
            \App\Models\User::whereKey($identity->user_id)->lockForUpdate()->first(); // serialise concurrent unlinks
            $count = UserIdentity::where('user_id', $identity->user_id)->count();
            if ($count <= 1) {
                throw ProfileApiException::make('last_identity', 'Oxirgi kirish usulini o\'chirib bo\'lmaydi.', 422);
            }
            $identity->delete();
        });
    }
}
