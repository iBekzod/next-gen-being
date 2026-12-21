<?php

namespace App\Domain\Profile\Console;

use App\Domain\Profile\Services\ReservationSweeper;
use Illuminate\Console\Command;

class SweepReservations extends Command
{
    protected $signature = 'profile:sweep-reservations';
    protected $description = 'Close stale AI jobs and refund quota reservations whose request died';

    public function handle(ReservationSweeper $sweeper): int
    {
        $r = $sweeper->sweep();
        $this->info("stale_jobs={$r['stale_jobs']} released={$r['released']} extended={$r['extended']}");

        return self::SUCCESS;
    }
}
