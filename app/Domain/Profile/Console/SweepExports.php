<?php

namespace App\Domain\Profile\Console;

use App\Domain\Profile\Services\ExportSweeper;
use Illuminate\Console\Command;

class SweepExports extends Command
{
    protected $signature = 'profile:sweep-exports';
    protected $description = 'Fail stuck exports and delete expired PDF files';

    public function handle(ExportSweeper $s): int
    {
        $r = $s->sweep();
        $this->info("failed={$r['failed']} expired={$r['expired']}");

        return self::SUCCESS;
    }
}
