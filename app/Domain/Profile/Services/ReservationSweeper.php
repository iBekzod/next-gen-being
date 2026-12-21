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
        $cvQuery = fn () => AiJob::where('kind', 'cv')->whereIn('status', AiJob::ACTIVE)
            ->where('created_at', '<', $now->copy()->subMinutes((int) config('profile.ai.cv_stale_minutes')));
        $cvStale = $cvQuery()->get(['id', 'message_id']);
        if ($cvStale->isNotEmpty()) {
            $ids = $cvStale->pluck('id')->all();
            $stale += AiJob::whereIn('id', $ids)->whereIn('status', AiJob::ACTIVE)
                ->update(['status' => 'failed', 'error_code' => 'stale', 'finished_at' => $now, 'input_encrypted' => null, 'updated_at' => $now]);
            // the pending CV chat message must not stay pending forever; a leftover original goes with it
            \App\Domain\Profile\Models\ProfileMessage::whereIn('id', $cvStale->pluck('message_id')->filter()->all())->where('status', 'pending')->update(['status' => 'failed']);
            $disk = \Illuminate\Support\Facades\Storage::disk(config('profile.storage_disk'));
            foreach (\Illuminate\Support\Facades\DB::table('profile_assets')->whereIn('id', $ids)->whereNotNull('storage_path')->get() as $a) {
                $disk->delete($a->storage_path);
                \Illuminate\Support\Facades\DB::table('profile_assets')->where('id', $a->id)->update(['storage_path' => null, 'status' => 'deleted', 'updated_at' => $now]);
            }
        }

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
