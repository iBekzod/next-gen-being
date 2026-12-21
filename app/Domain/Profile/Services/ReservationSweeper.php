<?php

namespace App\Domain\Profile\Services;

use App\Domain\Profile\Models\AiJob;
use App\Domain\Profile\Models\QuotaReservation;

/**
 * Crash recovery (plan 2.1). Order matters: (1) close stale jobs, (2) only then settle reservations, so a reservation is
 * never refunded while its job could still commit.
 */
class ReservationSweeper
{
    public function __construct(private readonly QuotaService $quota)
    {
    }

    /** @return array{stale_jobs:int,released:int,extended:int} */
    public function sweep(): array
    {
        $now = now();
        $stale = AiJob::where('kind', 'chat')->where('status', 'running')
            ->where('started_at', '<', $now->copy()->subSeconds((int) config('profile.ai.chat_stale_seconds')))
            ->update(['status' => 'failed', 'error_code' => 'stale', 'finished_at' => $now, 'updated_at' => $now]);
        $stale += AiJob::where('kind', 'cv')->whereIn('status', AiJob::ACTIVE)
            ->where('created_at', '<', $now->copy()->subMinutes((int) config('profile.ai.cv_stale_minutes')))
            ->update(['status' => 'failed', 'error_code' => 'stale', 'finished_at' => $now, 'input_encrypted' => null, 'updated_at' => $now]);

        $released = $extended = 0;
        QuotaReservation::where('status', 'reserved')->where('expires_at', '<', $now)->orderBy('created_at')->each(function (QuotaReservation $r) use ($now, &$released, &$extended) {
            $job = $r->ai_job_id ? AiJob::find($r->ai_job_id) : null;
            if ($job && $job->isActive() && $job->created_at->gt($now->copy()->subMinutes((int) config('profile.ai.cv_stale_minutes')))) {
                $r->update(['expires_at' => $now->copy()->addMinutes(5)]); // a live job keeps its charge
                $extended++;

                return;
            }
            if ($this->quota->release($r)) {
                $released++;
            }
        });

        return ['stale_jobs' => $stale, 'released' => $released, 'extended' => $extended];
    }
}
