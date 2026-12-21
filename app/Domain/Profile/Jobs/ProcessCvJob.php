<?php

namespace App\Domain\Profile\Jobs;

use App\Domain\Profile\Services\CvPipeline;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Carries only the ai_jobs id: CV text/bytes never travel through the queue payload. */
class ProcessCvJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 600;

    public function __construct(public readonly string $aiJobId, public readonly string $locale = 'uz')
    {
        $this->queue = (string) config('profile.cv.queue', 'default');
    }

    public function handle(CvPipeline $pipeline): void
    {
        $pipeline->run($this->aiJobId, $this->locale);
    }

    public function failed(\Throwable $e): void
    {
        // worker killed / timed out: the sweeper closes the job and refunds the reservation within minutes
    }
}
