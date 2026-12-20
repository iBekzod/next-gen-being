<?php

namespace App\Domain\Profile\Console;

use App\Domain\Profile\Actions\PurgeDeletedAccounts;
use App\Domain\Profile\Models\IdempotencyKey;
use App\Domain\Profile\Models\OtpChallenge;
use App\Domain\Profile\Models\RefreshToken;
use App\Domain\Profile\Models\SlugReservation;
use Illuminate\Console\Command;

class PruneProfileData extends Command
{
    protected $signature = 'profile:prune';
    protected $description = 'Purge accounts past the 30-day grace period and delete expired OTP/refresh/idempotency/slug-hold rows';

    public function handle(PurgeDeletedAccounts $purge): int
    {
        $accounts = $purge->handle();
        $otp = OtpChallenge::where('created_at', '<', now()->subDay())->delete();
        // Rotated tokens must outlive their rotation (reuse detection) until they would have expired anyway.
        $refresh = RefreshToken::where('expires_at', '<', now()->subDay())->delete();
        $idem = IdempotencyKey::where('expires_at', '<', now())->delete();
        $slugs = SlugReservation::whereNotNull('until')->where('until', '<', now()->subDay())->delete();

        $this->info("purged_accounts={$accounts} otp={$otp} refresh={$refresh} idempotency={$idem} slug_holds={$slugs}");

        return self::SUCCESS;
    }
}
