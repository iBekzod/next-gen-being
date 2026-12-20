<?php

namespace App\Domain\Profile\Actions;

use App\Domain\Profile\Models\ProfileAccount;
use App\Domain\Profile\Models\UserIdentity;
use App\Domain\Profile\Services\AppleClient;
use App\Domain\Profile\Services\TokenService;
use App\Domain\Profile\Support\ProfileApiException;
use App\Domain\Profile\Support\VerifiedIdentity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Login / sign-up from a proven credential.
 *
 * Linking rules (design-reviewer v0.2 item 3, no pre-hijack):
 *  - a known (provider, subject) logs in its user;
 *  - an UNKNOWN provider identity whose verified email already belongs to another user is REFUSED (409),
 *    never merged: the person must sign in with the original method and link from inside the session;
 *  - the email-code method proves mailbox control, so it may sign in to the user owning that mailbox;
 *    if that user's email was never verified (possible pre-registered squatter account) the password and
 *    all old sessions are wiped first.
 */
class AuthenticateWithIdentity
{
    public function __construct(private readonly TokenService $tokens, private readonly AppleClient $apple)
    {
    }

    /** @return array{user:User, tokens:array, is_new:bool} */
    public function handle(VerifiedIdentity $v, array $device = [], ?string $locale = null): array
    {
        if (in_array($v->provider, ['google', 'apple'], true) && $v->email !== null && ! $v->emailVerified) {
            throw ProfileApiException::make('email_not_verified', 'Provayderdagi email tasdiqlanmagan.', 401, 'email');
        }

        try {
            [$user, $identity, $isNew] = DB::transaction(fn () => $this->resolve($v, $locale));
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // two first logins raced (same email/subject): the loser re-resolves against the winner's rows
            [$user, $identity, $isNew] = DB::transaction(fn () => $this->resolve($v, $locale));
        }

        if ($user->is_active === false) {
            throw ProfileApiException::make('account_disabled', 'Hisob o\'chirilgan yoki bloklangan.', 403);
        }

        if ($v->provider === 'apple' && $v->appleAuthorizationCode) {
            if ($rt = $this->apple->exchangeCode($v->appleAuthorizationCode)) {
                $identity->forceFill(['apple_refresh_token' => $rt])->save();
            }
        }

        return ['user' => $user, 'tokens' => $this->tokens->issueNewSession($user, $device), 'is_new' => $isNew];
    }

    /** @return array{0:User,1:UserIdentity,2:bool} */
    private function resolve(VerifiedIdentity $v, ?string $locale): array
    {
        $identity = UserIdentity::where('provider', $v->provider)->where('subject', $v->subject)->lockForUpdate()->first();

        // Users who signed up on the blog with Google already carry the Google `sub` in users.oauth_provider_id.
        if (! $identity && $v->provider === 'google') {
            $legacy = User::where('oauth_provider', 'google')->where('oauth_provider_id', $v->subject)->first();
            if ($legacy) {
                $identity = $this->createIdentity($legacy, $v);
            }
        }

        if ($identity) {
            $user = $identity->user;
            $identity->forceFill(['last_login_at' => now()])->save();
            $this->ensureAccount($user, false, $locale);

            return [$user, $identity, false];
        }

        $owner = $v->email ? $this->userByEmail($v->email) : null;

        if ($owner) {
            if ($v->provider !== 'email') {
                $methods = UserIdentity::where('user_id', $owner->id)->pluck('provider')->unique()->values()->all();
                throw ProfileApiException::make(
                    'account_exists',
                    'Bu email bilan hisob mavjud. Avval o\'sha usul bilan kiring, keyin sozlamalardan yangi usulni ulang.',
                    409, 'email', ['methods' => $methods ?: ['password']],
                );
            }
            // Mailbox control proven by the code.
            if ($owner->email_verified_at === null) {
                $this->wipeSquatterCredentials($owner);
            }
            $user = $owner;
            $isNew = false;
        } else {
            $user = $this->createUser($v);
            $isNew = true;
        }

        $identity = $this->createIdentity($user, $v);
        $this->ensureAccount($user, $isNew, $locale);

        return [$user, $identity, $isNew];
    }

    private function userByEmail(string $email): ?User
    {
        $email = mb_strtolower($email);
        $u = User::whereRaw('lower(email) = ?', [$email])->first();
        if ($u) {
            return $u;
        }
        $id = UserIdentity::where('email', $email)->where('email_verified', true)->first();

        return $id?->user;
    }

    private function createUser(VerifiedIdentity $v): User
    {
        $email = $v->email ?? 'u-'.Str::lower(Str::random(16)).'@noemail.profile.invalid';
        $name = $v->name ?: Str::title(Str::before($v->email ?? 'User', '@'));
        $user = new User(['name' => Str::limit($name ?: 'User', 120, ''), 'email' => $email, 'password' => Hash::make(Str::random(48))]);
        $user->email_verified_at = $v->email && $v->emailVerified ? now() : null;
        $user->save();

        return $user->refresh();
    }

    private function createIdentity(User $user, VerifiedIdentity $v): UserIdentity
    {
        return UserIdentity::create([
            'user_id' => $user->id,
            'provider' => $v->provider,
            'subject' => $v->subject,
            'email' => $v->email,
            'email_verified' => $v->emailVerified,
            'label' => $v->label ?? ($v->email ? \App\Domain\Profile\Support\Hmac::maskEmail($v->email) : null),
            'last_login_at' => now(),
        ]);
    }

    private function ensureAccount(User $user, bool $isNew, ?string $locale): void
    {
        $acc = ProfileAccount::firstOrCreate(['user_id' => $user->id], [
            'created_via_app' => $isNew,
            'locale' => in_array($locale, ['uz', 'uz-Cyrl', 'ru', 'en'], true) ? $locale : 'uz',
        ]);
        if ($acc->purged_at) { // data was purged earlier: start over as a fresh account
            $acc->update(['purged_at' => null, 'deletion_requested_at' => null, 'purge_after' => null, 'restored_at' => null, 'apple_revoke_state' => null]);
        }
    }

    private function wipeSquatterCredentials(User $user): void
    {
        $user->forceFill([
            'email_verified_at' => now(),
            'password' => Hash::make(Str::random(48)),
            'password_updated_at' => now(),
            'remember_token' => Str::random(10),
        ])->save();
        UserIdentity::where('user_id', $user->id)->delete();
        $this->tokens->revokeAllForUser($user, 'squatter_wipe');
        $user->tokens()->delete();
    }
}
