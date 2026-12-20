<?php

namespace App\Domain\Profile\Http\Controllers;

use App\Domain\Profile\Actions\AuthenticateWithIdentity;
use App\Domain\Profile\Actions\LinkIdentity;
use App\Domain\Profile\Actions\UnlinkIdentity;
use App\Domain\Profile\Http\Resources\MeResource;
use App\Domain\Profile\Models\RefreshToken;
use App\Domain\Profile\Models\UserIdentity;
use App\Domain\Profile\Services\NonceStore;
use App\Domain\Profile\Services\OidcVerifier;
use App\Domain\Profile\Services\OtpService;
use App\Domain\Profile\Services\TokenService;
use App\Domain\Profile\Support\ProfileApiException;
use App\Domain\Profile\Support\VerifiedIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AuthController
{
    public function __construct(
        private readonly OidcVerifier $oidc,
        private readonly OtpService $otp,
        private readonly NonceStore $nonces,
        private readonly TokenService $tokens,
        private readonly AuthenticateWithIdentity $signIn,
    ) {
    }

    public function nonce(): JsonResponse
    {
        return response()->json(['nonce' => $this->nonces->issue(), 'expires_in' => (int) config('profile.auth.nonce_ttl_seconds')]);
    }

    public function google(Request $request): JsonResponse
    {
        $d = $request->validate(['id_token' => 'required|string|max:8192', 'nonce' => 'nullable|string|max:128'] + $this->deviceRules());

        return $this->session($this->signIn->handle($this->oidc->google($d['id_token'], $d['nonce'] ?? null), $this->device($request, $d), $this->locale($request)));
    }

    public function apple(Request $request): JsonResponse
    {
        $d = $request->validate([
            'id_token' => 'required|string|max:8192', 'nonce' => 'required|string|max:128',
            'authorization_code' => 'nullable|string|max:2048', 'name' => 'nullable|string|max:120',
        ] + $this->deviceRules());
        $v = $this->oidc->apple($d['id_token'], $d['nonce'], $d['authorization_code'] ?? null);
        if (! empty($d['name'])) { // Apple gives the name once, to the app only
            $v = new VerifiedIdentity($v->provider, $v->subject, $v->email, $v->emailVerified, $d['name'], $v->label, $v->appleAuthorizationCode);
        }

        return $this->session($this->signIn->handle($v, $this->device($request, $d), $this->locale($request)));
    }

    public function emailRequest(Request $request): JsonResponse
    {
        $d = $request->validate(['email' => 'required|string|max:254']);
        $this->otp->request('email', $d['email'], 'login', null, $this->locale($request), $request->ip());

        return $this->requested('email');
    }

    public function emailVerify(Request $request): JsonResponse
    {
        $d = $request->validate(['email' => 'required|string|max:254', 'code' => ['required', 'regex:/^\d{6}$/']] + $this->deviceRules());
        $v = $this->otp->verify('email', $d['email'], $d['code'], 'login', null, $request->ip());

        return $this->session($this->signIn->handle($v, $this->device($request, $d), $this->locale($request)));
    }

    public function phoneRequest(Request $request): JsonResponse
    {
        $d = $request->validate(['phone' => 'required|string|max:32']);
        $this->otp->request('phone', $d['phone'], 'login', null, $this->locale($request), $request->ip());

        return $this->requested('phone');
    }

    public function phoneVerify(Request $request): JsonResponse
    {
        $d = $request->validate(['phone' => 'required|string|max:32', 'code' => ['required', 'regex:/^\d{6}$/']] + $this->deviceRules());
        $v = $this->otp->verify('phone', $d['phone'], $d['code'], 'login', null, $request->ip());

        return $this->session($this->signIn->handle($v, $this->device($request, $d), $this->locale($request)));
    }

    public function refresh(Request $request): JsonResponse
    {
        $d = $request->validate(['refresh_token' => 'required|string|max:200'] + $this->deviceRules());

        return response()->json($this->tokens->refresh($d['refresh_token'], $this->device($request, $d)));
    }

    /** Works with a still valid access token OR with the refresh token (access may already be expired). */
    public function logout(Request $request): JsonResponse
    {
        $request->validate(['refresh_token' => 'nullable|string|max:200']);
        $family = null;
        if ($rt = $request->input('refresh_token')) {
            $family = RefreshToken::where('token_hash', hash('sha256', (string) $rt))->value('family_id');
        }
        $family ??= TokenService::familyOf(auth('sanctum')->user()?->currentAccessToken());
        if ($family) {
            $this->tokens->revokeFamily($family);
        }

        return response()->json([], 204);
    }

    public function logoutAll(Request $request): JsonResponse
    {
        $this->tokens->revokeAllForUser($request->user());

        return response()->json([], 204);
    }

    public function devices(Request $request): JsonResponse
    {
        $current = TokenService::familyOf($request->user()->currentAccessToken());
        $rows = RefreshToken::where('user_id', $request->user()->id)->whereNull('revoked_at')->whereNull('rotated_at')
            ->where('expires_at', '>', now())->orderByDesc('last_used_at')->get();

        return response()->json(['data' => $rows->map(fn ($r) => [
            'id' => $r->family_id, 'device_name' => $r->device_name, 'platform' => $r->platform,
            'last_used_at' => $r->last_used_at?->toIso8601String(), 'current' => $r->family_id === $current,
        ])->values()]);
    }

    public function revokeDevice(Request $request, string $family): JsonResponse
    {
        // Scoped to the caller's own sessions: someone else's family id is indistinguishable from a missing one.
        $owns = RefreshToken::where('user_id', $request->user()->id)->where('family_id', $family)->exists();
        abort_unless($owns, 404);
        $this->tokens->revokeFamily($family, 'device_revoked');

        return response()->json([], 204);
    }

    public function link(Request $request, LinkIdentity $link): JsonResponse
    {
        $d = $request->validate([
            'provider' => ['required', Rule::in(['google', 'apple', 'email', 'phone'])],
            'id_token' => 'required_if:provider,google,apple|nullable|string|max:8192',
            'nonce' => 'nullable|string|max:128',
            'authorization_code' => 'nullable|string|max:2048',
            'email' => 'required_if:provider,email|nullable|string|max:254',
            'phone' => 'required_if:provider,phone|nullable|string|max:32',
            'code' => ['required_if:provider,email,phone', 'nullable', 'regex:/^\d{6}$/'],
        ]);
        $user = $request->user();
        $v = match ($d['provider']) {
            'google' => $this->oidc->google($d['id_token'], $d['nonce'] ?? null),
            'apple' => $this->oidc->apple($d['id_token'], $d['nonce'] ?? null, $d['authorization_code'] ?? null),
            'email' => $this->otp->verify('email', $d['email'], $d['code'], 'link', $user->id, $request->ip()),
            'phone' => $this->otp->verify('phone', $d['phone'], $d['code'], 'link', $user->id, $request->ip()),
        };
        $link->handle($user, $v);

        return (new MeResource($user))->response()->setStatusCode(201);
    }

    /** Link flow step 1 for email/phone: the code is bound to the logged-in user. */
    public function linkRequest(Request $request): JsonResponse
    {
        $d = $request->validate([
            'provider' => ['required', Rule::in(['email', 'phone'])],
            'email' => 'required_if:provider,email|nullable|string|max:254',
            'phone' => 'required_if:provider,phone|nullable|string|max:32',
        ]);
        $target = $d['provider'] === 'email' ? $d['email'] : $d['phone'];
        $this->otp->request($d['provider'], $target, 'link', $request->user()->id, $this->locale($request), $request->ip());

        return $this->requested($d['provider']);
    }

    public function unlink(Request $request, string $identity, UnlinkIdentity $unlink): JsonResponse
    {
        $model = UserIdentity::findOrFail($identity);
        Gate::authorize('delete', $model);
        $unlink->handle($model);

        return response()->json([], 204);
    }

    private function session(array $r): JsonResponse
    {
        return response()->json($r['tokens'] + ['is_new_user' => $r['is_new'], 'user' => (new MeResource($r['user']))->resolve()], $r['is_new'] ? 201 : 200);
    }

    private function requested(string $channel): JsonResponse
    {
        // Same answer whether or not the target is known (no account enumeration).
        return response()->json(['ok' => true, 'resend_after' => (int) config("profile.auth.".($channel === 'email' ? 'email_code' : 'phone_otp').".resend_seconds")], 202);
    }

    private function deviceRules(): array
    {
        return ['device_name' => 'nullable|string|max:120', 'platform' => ['nullable', Rule::in(['ios', 'android', 'web'])]];
    }

    private function device(Request $request, array $d): array
    {
        return ['device_name' => $d['device_name'] ?? null, 'platform' => $d['platform'] ?? null, 'user_agent' => $request->userAgent()];
    }

    private function locale(Request $request): string
    {
        $l = strtolower(substr((string) $request->header('Accept-Language', 'uz'), 0, 2));

        return in_array($l, ['uz', 'ru', 'en'], true) ? $l : 'uz';
    }
}
