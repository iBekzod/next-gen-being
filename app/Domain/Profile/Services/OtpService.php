<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Mail\LoginCodeMail;
use App\Domain\Profile\Models\OtpChallenge;
use App\Domain\Profile\Support\Hmac;
use App\Domain\Profile\Support\ProfileApiException;
use App\Domain\Profile\Support\VerifiedIdentity;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Email code (and, behind a flag, phone OTP). Codes are 6 digits, stored only as a keyed hash,
 * single use, limited attempts; 3 failures on a target block it for 15 minutes.
 */
class OtpService
{
    public function __construct(private readonly PhoneOtpSender $phone)
    {
    }

    public function request(string $channel, string $rawTarget, string $purpose, ?int $userId, string $lang = 'uz'): void
    {
        $cfg = $this->cfg($channel);
        $target = $this->normalize($channel, $rawTarget);
        $hash = $this->targetHash($channel, $target);

        $this->assertNotBlocked($hash);

        $last = OtpChallenge::where('target_hash', $hash)->latest('created_at')->first();
        if ($last && $last->created_at->gt(now()->subSeconds($cfg['resend_seconds']))) {
            $wait = max(1, $cfg['resend_seconds'] - (int) abs(now()->diffInSeconds($last->created_at)));
            throw new ProfileApiException('otp_resend_wait', 'Kodni qayta yuborish uchun biroz kuting.', 429, null, ['Retry-After' => $wait], ['retry_after' => $wait]);
        }
        $today = OtpChallenge::where('target_hash', $hash)->where('created_at', '>', now()->subDay())->count();
        if ($today >= $cfg['per_day']) {
            throw new ProfileApiException('otp_daily_limit', 'Bugungi kod limiti tugadi. Ertaga urinib ko\'ring.', 429, null, ['Retry-After' => 3600]);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $challenge = DB::transaction(function () use ($channel, $hash, $purpose, $userId, $cfg, $code) {
            OtpChallenge::where('target_hash', $hash)->whereNull('consumed_at')->update(['consumed_at' => now()]);
            $c = new OtpChallenge([
                'channel' => $channel, 'target_hash' => $hash, 'purpose' => $purpose, 'user_id' => $userId,
                'max_attempts' => $cfg['max_attempts'], 'expires_at' => now()->addMinutes($cfg['ttl_minutes']),
            ]);
            $c->id = (string) \Illuminate\Support\Str::uuid();
            $c->code_hash = $this->codeHash($c->id, $code);
            $c->created_at = now();
            $c->save();

            return $c;
        });

        try {
            if ($channel === 'email') {
                Mail::to($target)->send(new LoginCodeMail($code, $cfg['ttl_minutes'], $lang));
            } else {
                $this->phone->send($target, $code, $lang);
            }
        } catch (\Throwable $e) {
            $challenge->delete(); // an undelivered code must not count against the user
            throw $e;
        }
    }

    public function verify(string $channel, string $rawTarget, string $code, string $purpose, ?int $userId): VerifiedIdentity
    {
        $cfg = $this->cfg($channel);
        $target = $this->normalize($channel, $rawTarget);
        $hash = $this->targetHash($channel, $target);

        $this->assertNotBlocked($hash);

        $ok = DB::transaction(function () use ($hash, $code, $purpose, $userId) {
            $q = OtpChallenge::where('target_hash', $hash)->where('purpose', $purpose)
                ->whereNull('consumed_at')->where('expires_at', '>', now())->latest('created_at')->lockForUpdate();
            if ($purpose === 'link') {
                $q->where('user_id', $userId);
            }
            $c = $q->first();
            if (! $c) {
                return false;
            }
            if (hash_equals($c->code_hash, $this->codeHash($c->id, $code))) {
                $c->forceFill(['consumed_at' => now()])->save();

                return true;
            }
            $c->attempts++;
            if ($c->attempts >= $c->max_attempts) {
                $c->consumed_at = now();
            }
            $c->save();

            return false;
        });

        if (! $ok) {
            $this->recordFailure($hash, $cfg);
            throw ProfileApiException::make('invalid_code', 'Kod noto\'g\'ri yoki muddati tugagan.', 422, 'code');
        }
        $this->store()->forget($this->key('fail:'.$hash));

        return $channel === 'email'
            ? new VerifiedIdentity('email', $target, $target, true, null, Hmac::maskEmail($target))
            : new VerifiedIdentity('phone', $hash, null, false, null, Hmac::maskPhone($target));
    }

    public function normalize(string $channel, string $raw): string
    {
        if ($channel === 'email') {
            $e = Hmac::normalizeEmail($raw);
            if (strlen($e) > 254 || ! filter_var($e, FILTER_VALIDATE_EMAIL)) {
                throw ProfileApiException::make('invalid_email', 'Email noto\'g\'ri.', 422, 'email');
            }

            return $e;
        }
        $p = preg_replace('/[\s\-()]/', '', $raw);
        if (! preg_match('/^\+[1-9]\d{7,14}$/', (string) $p)) {
            throw ProfileApiException::make('invalid_phone', 'Telefon raqami xalqaro formatda bo\'lishi kerak (+998...).', 422, 'phone');
        }

        return $p;
    }

    private function cfg(string $channel): array
    {
        if ($channel === 'phone') {
            if (! config('profile.auth.phone_otp.enabled')) {
                throw ProfileApiException::make('feature_disabled', 'Telefon orqali kirish hozircha mavjud emas.', 404);
            }

            return config('profile.auth.phone_otp');
        }

        return config('profile.auth.email_code');
    }

    private function targetHash(string $channel, string $normalized): string
    {
        return Hmac::hash('otp-target:'.$channel, $normalized);
    }

    private function codeHash(string $challengeId, string $code): string
    {
        return Hmac::hash('otp-code', $challengeId.'|'.$code);
    }

    private function assertNotBlocked(string $hash): void
    {
        $until = $this->store()->get($this->key('block:'.$hash));
        if ($until) {
            $wait = max(1, $until - time());
            throw new ProfileApiException('otp_blocked', 'Juda ko\'p noto\'g\'ri urinish. Keyinroq urinib ko\'ring.', 429, null, ['Retry-After' => $wait], ['retry_after' => $wait]);
        }
    }

    private function recordFailure(string $hash, array $cfg): void
    {
        $store = $this->store();
        $key = $this->key('fail:'.$hash);
        $store->add($key, 0, now()->addMinutes($cfg['block_minutes']));
        $n = $store->increment($key);
        if ($n >= $cfg['max_attempts']) {
            $store->put($this->key('block:'.$hash), time() + $cfg['block_minutes'] * 60, now()->addMinutes($cfg['block_minutes']));
            $store->forget($key);
            OtpChallenge::where('target_hash', $hash)->whereNull('consumed_at')->update(['consumed_at' => now()]);
        }
    }

    private function key(string $k): string
    {
        return config('profile.cache_prefix').'otp:'.$k;
    }

    private function store(): \Illuminate\Contracts\Cache\Repository
    {
        return Cache::store(config('profile.cache_store'));
    }
}
