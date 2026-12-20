<?php

namespace App\Domain\Profile\Jobs;

use App\Domain\Profile\Models\ProfileAccount;
use App\Domain\Profile\Models\UserIdentity;
use App\Domain\Profile\Services\AppleClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Apple 5.1.1(v): revoke the Sign in with Apple token when the account is deleted.
 * Carries only the user id; the (encrypted) token is read from the DB at run time.
 */
class RevokeAppleTokenJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public function __construct(public int $userId)
    {
    }

    public function backoff(): array
    {
        return [60, 300, 1800, 7200];
    }

    public function handle(AppleClient $apple): void
    {
        $account = ProfileAccount::where('user_id', $this->userId)->first();
        if ($account && ! $account->isPendingDeletion()) {
            return; // restored (or purged) in the meantime: do not revoke a live account's token
        }
        $identities = UserIdentity::where('user_id', $this->userId)->where('provider', 'apple')->whereNotNull('apple_refresh_token')->get();

        if ($identities->isEmpty()) {
            $account?->update(['apple_revoke_state' => 'skipped']);

            return;
        }
        if (! $apple->configured()) {
            Log::warning('profile.apple.revoke_skipped_not_configured', ['user_id' => $this->userId]);
            $account?->update(['apple_revoke_state' => 'skipped']);

            return;
        }
        foreach ($identities as $identity) {
            if (! $apple->revoke($identity->apple_refresh_token)) {
                throw new \RuntimeException('Apple revoke rejected'); // retried with backoff
            }
            $identity->forceFill(['apple_refresh_token' => null])->save();
        }
        $account?->update(['apple_revoke_state' => 'done']);
    }

    public function failed(\Throwable $e): void
    {
        ProfileAccount::where('user_id', $this->userId)->update(['apple_revoke_state' => 'failed']);
        Log::error('profile.apple.revoke_failed', ['user_id' => $this->userId]);
    }
}
