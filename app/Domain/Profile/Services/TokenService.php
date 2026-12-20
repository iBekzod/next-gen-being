<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Models\RefreshToken;
use App\Domain\Profile\Support\ProfileApiException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Access token = Sanctum personal access token (15 min, ability profile:app, name profile-access:<family>).
 * Refresh token = our own table (hash only), rotated on every use. Replaying an already rotated
 * token means theft: the whole family (and its access tokens) is revoked.
 */
class TokenService
{
    public const ACCESS_PREFIX = 'profile-access:';
    public const ABILITY = 'profile:app';

    /** @return array<string,mixed> */
    public function issueNewSession(User $user, array $device = []): array
    {
        return $this->issue($user, (string) Str::uuid(), $device);
    }

    public function refresh(string $plain, array $device = []): array
    {
        $hash = $this->hash($plain);
        $failure = null;
        $result = null;

        DB::transaction(function () use ($hash, $device, &$failure, &$result) {
            $row = RefreshToken::where('token_hash', $hash)->lockForUpdate()->first();
            if (! $row) {
                $failure = ['invalid_refresh', 'Refresh token noto\'g\'ri.'];

                return;
            }
            if ($row->revoked_at) {
                $failure = ['invalid_refresh', 'Sessiya tugagan. Qayta kiring.'];

                return;
            }
            if ($row->rotated_at) {
                $grace = (int) config('profile.auth.refresh_reuse_grace_seconds');
                if ($grace <= 0 || $row->rotated_at->lt(now()->subSeconds($grace))) {
                    // Reuse of a rotated token: assume theft, kill the family.
                    $this->revokeFamilyRows($row->family_id, 'reuse_detected');
                    $failure = ['refresh_reused', 'Xavfsizlik sababli sessiya yopildi. Qayta kiring.'];

                    return;
                }
            }
            if ($row->expires_at->isPast()) {
                $this->revokeFamilyRows($row->family_id, 'expired');
                $failure = ['refresh_expired', 'Sessiya muddati tugagan. Qayta kiring.'];

                return;
            }

            $user = User::find($row->user_id);
            if (! $user || $user->is_active === false) {
                $this->revokeFamilyRows($row->family_id, 'user_inactive');
                $failure = ['invalid_refresh', 'Hisob faol emas.'];

                return;
            }

            $row->forceFill(['rotated_at' => now(), 'last_used_at' => now()])->save();
            $this->deleteAccessTokens($row->family_id);
            $result = $this->issue($user, $row->family_id, array_filter($device) + [
                'device_name' => $row->device_name, 'platform' => $row->platform, 'user_agent' => $row->user_agent,
            ], $row);
        });

        if ($failure) {
            throw ProfileApiException::make($failure[0], $failure[1], 401);
        }

        return $result;
    }

    public function revokeFamily(string $familyId, string $reason = 'logout'): void
    {
        DB::transaction(fn () => $this->revokeFamilyRows($familyId, $reason));
    }

    public function revokeAllForUser(User $user, string $reason = 'logout_all'): void
    {
        DB::transaction(function () use ($user, $reason) {
            RefreshToken::where('user_id', $user->id)->whereNull('revoked_at')
                ->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
            PersonalAccessToken::where('tokenable_type', $user->getMorphClass())
                ->where('tokenable_id', $user->id)
                ->where('name', 'like', self::ACCESS_PREFIX.'%')->delete();
        });
    }

    public static function familyOf(?PersonalAccessToken $token): ?string
    {
        if (! $token || ! str_starts_with((string) $token->name, self::ACCESS_PREFIX)) {
            return null;
        }

        return substr($token->name, strlen(self::ACCESS_PREFIX));
    }

    private function issue(User $user, string $familyId, array $device, ?RefreshToken $previous = null): array
    {
        $accessExpires = now()->addMinutes((int) config('profile.auth.access_ttl_minutes'));
        $access = $user->createToken(self::ACCESS_PREFIX.$familyId, [self::ABILITY], $accessExpires);

        $plain = 'pbr_'.rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $refreshExpires = now()->addDays((int) config('profile.auth.refresh_ttl_days'));
        $row = RefreshToken::create([
            'user_id' => $user->id,
            'family_id' => $familyId,
            'token_hash' => $this->hash($plain),
            'device_name' => isset($device['device_name']) ? Str::limit((string) $device['device_name'], 120, '') : null,
            'platform' => $device['platform'] ?? null,
            'user_agent' => isset($device['user_agent']) ? Str::limit((string) $device['user_agent'], 255, '') : null,
            'expires_at' => $refreshExpires,
            'last_used_at' => now(),
        ]);
        $previous?->forceFill(['replaced_by_id' => $row->id])->save();

        return [
            'token_type' => 'Bearer',
            'access_token' => $access->plainTextToken,
            'access_expires_at' => $accessExpires->toIso8601String(),
            'refresh_token' => $plain,
            'refresh_expires_at' => $refreshExpires->toIso8601String(),
        ];
    }

    private function revokeFamilyRows(string $familyId, string $reason): void
    {
        RefreshToken::where('family_id', $familyId)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoked_reason' => $reason]);
        $this->deleteAccessTokens($familyId);
    }

    private function deleteAccessTokens(string $familyId): void
    {
        PersonalAccessToken::where('name', self::ACCESS_PREFIX.$familyId)->delete();
    }

    private function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }
}
