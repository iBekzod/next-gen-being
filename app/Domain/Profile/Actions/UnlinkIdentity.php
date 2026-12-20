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
            if ($identity->provider === 'google') {
                // legacy blog Google link would otherwise re-create the identity on next login
                \App\Models\User::where('id', $identity->user_id)->where('oauth_provider', 'google')->where('oauth_provider_id', $identity->subject)
                    ->update(['oauth_provider' => null, 'oauth_provider_id' => null]);
            }
            $identity->delete();
        });
    }
}
