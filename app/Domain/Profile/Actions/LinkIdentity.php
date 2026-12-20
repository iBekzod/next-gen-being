<?php

namespace App\Domain\Profile\Actions;

use App\Domain\Profile\Models\UserIdentity;
use App\Domain\Profile\Services\AppleClient;
use App\Domain\Profile\Support\Hmac;
use App\Domain\Profile\Support\ProfileApiException;
use App\Domain\Profile\Support\VerifiedIdentity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Adds a sign-in method to the CURRENT logged-in user only. Never merges two existing users. */
class LinkIdentity
{
    public function __construct(private readonly AppleClient $apple)
    {
    }

    public function handle(User $user, VerifiedIdentity $v): UserIdentity
    {
        if (in_array($v->provider, ['google', 'apple'], true) && $v->email !== null && ! $v->emailVerified) {
            throw ProfileApiException::make('email_not_verified', 'Provayderdagi email tasdiqlanmagan.', 401, 'email');
        }

        $identity = DB::transaction(function () use ($user, $v) {
            // Serialise concurrent link requests for this user.
            User::whereKey($user->id)->lockForUpdate()->first();

            $existing = UserIdentity::where('provider', $v->provider)->where('subject', $v->subject)->first();
            if ($existing) {
                if ($existing->user_id === $user->id) {
                    return $existing; // idempotent
                }
                throw ProfileApiException::make('identity_taken', 'Bu kirish usuli boshqa hisobga ulangan.', 409);
            }
            if (UserIdentity::where('user_id', $user->id)->where('provider', $v->provider)->exists()) {
                throw ProfileApiException::make('provider_already_linked', 'Bu turdagi usul allaqachon ulangan.', 409);
            }
            if ($v->email) {
                $email = mb_strtolower($v->email);
                $other = User::whereRaw('lower(email) = ?', [$email])->where('id', '!=', $user->id)->exists()
                    || UserIdentity::where('email', $email)->where('email_verified', true)->where('user_id', '!=', $user->id)->exists();
                if ($other) {
                    throw ProfileApiException::make('identity_taken', 'Bu email boshqa hisobda ishlatilgan.', 409, 'email');
                }
            }

            return UserIdentity::create([
                'user_id' => $user->id, 'provider' => $v->provider, 'subject' => $v->subject,
                'email' => $v->email, 'email_verified' => $v->emailVerified,
                'label' => $v->label ?? ($v->email ? Hmac::maskEmail($v->email) : null),
            ]);
        });

        if ($v->provider === 'apple' && $v->appleAuthorizationCode && ($rt = $this->apple->exchangeCode($v->appleAuthorizationCode))) {
            $identity->forceFill(['apple_refresh_token' => $rt])->save();
        }

        return $identity;
    }
}
