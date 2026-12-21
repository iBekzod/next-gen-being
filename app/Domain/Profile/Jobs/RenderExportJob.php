<?php

namespace App\Domain\Profile\Jobs;

use App\Domain\Profile\Export\PdfRenderer;
use App\Domain\Profile\Services\ExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Filesystem\Factory as Disks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

class RenderExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 90;

    public function __construct(public readonly string $exportId)
    {
        $this->queue = (string) config('profile.cv.queue', 'default');
    }

    public function handle(PdfRenderer $renderer, Disks $disks): void
    {
        app(ExportService::class)->render($this->exportId, $renderer, $disks);
    }

    public function failed(\Throwable $e): void
    {
        app(ExportService::class)->failFromQueue($this->exportId, 'render_failed');
    }
}
