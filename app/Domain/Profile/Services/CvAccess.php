<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Models\UserIdentity;
use App\Models\User;

/** CV upload is closed until legal sign-off: global flag or a verified-email allowlist (owner/test accounts). */
class CvAccess
{
    public function allowed(User $user): bool
    {
        if (config('profile.ai.real_cv_enabled')) {
            return true;
        }
        $list = (array) config('profile.ai.cv_allowlist');
        if (! $list) {
            return false;
        }

        return UserIdentity::where('user_id', $user->id)->where('email_verified', true)->whereIn(\Illuminate\Support\Facades\DB::raw('lower(email)'), $list)->exists();
    }
}
