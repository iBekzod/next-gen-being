<?php

namespace App\Domain\Profile\Console;

use App\Domain\Profile\Actions\PurgeDeletedAccounts;
use App\Domain\Profile\Models\IdempotencyKey;
use App\Domain\Profile\Models\OtpChallenge;
use App\Domain\Profile\Models\RefreshToken;
use App\Domain\Profile\Models\SlugReservation;
use App\Domain\Profile\Services\ReservationSweeper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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

        // M2: CV text must not outlive 24 h even if a job got stuck; files and failed chat rows have their own clocks
        $cv = DB::table('ai_jobs')->whereNotNull('input_encrypted')
            ->where(fn ($q) => $q->where('finished_at', '<', now()->subDay())->orWhere('created_at', '<', now()->subDay()))
            ->update(['input_encrypted' => null]);
        $disk = Storage::disk(config('profile.storage_disk'));
        $assets = 0;
        DB::table('profile_assets')->whereNotNull('storage_path')->where('expires_at', '<', now())->orderBy('created_at')->each(function ($a) use ($disk, &$assets) {
            $disk->delete($a->storage_path);
            DB::table('profile_assets')->where('id', $a->id)->update(['storage_path' => null, 'status' => 'deleted', 'updated_at' => now()]);
            $assets++;
        });
        $exports = 0;
        DB::table('exports')->where('status', '!=', 'expired')->where('expires_at', '<', now())->orderBy('created_at')->each(function ($e) use ($disk, &$exports) {
            if ($e->file_path) {
                $disk->delete($e->file_path);
            }
            DB::table('exports')->where('id', $e->id)->update(['file_path' => null, 'status' => 'expired', 'updated_at' => now()]);
            $exports++;
        });
        $failedMsgs = DB::table('profile_messages')->where('status', 'failed')->where('created_at', '<', now()->subDay())->delete();
        $swept = app(ReservationSweeper::class)->sweep();

        $this->info("purged_accounts={$accounts} otp={$otp} refresh={$refresh} idempotency={$idem} slug_holds={$slugs} cv_text={$cv} assets={$assets} exports={$exports} failed_messages={$failedMsgs} reservations_released={$swept['released']}");

        return self::SUCCESS;
    }
}
