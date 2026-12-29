<?php

namespace App\Console;

use App\Console\Commands\BookingLockProbe;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void {}

    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        Artisan::starting(function () {
            if (class_exists(BookingLockProbe::class)) {
                Artisan::command('slotlock:probe-booking {--space-id=space-1} {--start=} {--end=}', BookingLockProbe::class);
            }
        });
    }
}
