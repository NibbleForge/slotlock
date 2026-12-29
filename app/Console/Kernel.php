<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void
    {
    }

    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        \Illuminate\Support\Facades\Artisan::starting(function () {
            if (class_exists(\App\Console\Commands\BookingLockProbe::class)) {
                \Illuminate\Support\Facades\Artisan::command('slotlock:probe-booking {--space-id=space-1} {--start=} {--end=}', \App\Console\Commands\BookingLockProbe::class);
            }
        });
    }
}
