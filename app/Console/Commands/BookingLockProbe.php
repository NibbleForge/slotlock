<?php

namespace App\Console\Commands;

use App\Support\BookingLockGuard;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MongoDB\Laravel\Connection;

class BookingLockProbe extends Command
{
    protected $signature = 'slotlock:probe-booking {--space-id=space-1} {--start=} {--end=}';

    protected $description = 'Attempt one guarded booking write (spike probe).';

    public function handle(BookingLockGuard $guard): int
    {
        $spaceId = $this->option('space-id');
        $start = $this->option('start');
        $end = $this->option('end');

        if (! $start || ! $end) {
            $this->error('Both --start and --end are required.');

            return self::FAILURE;
        }

        /** @var Connection $conn */
        $conn = DB::connection('mongodb');
        $conn->getCollection('bookings')->deleteMany([]);
        $conn->getCollection('space_locks')->deleteMany([]);

        $result = $guard->attempt(
            $spaceId,
            Carbon::parse($start),
            Carbon::parse($end),
        );

        $this->line('Result: '.$result);
        $count = $conn->table('bookings')->count();
        $this->line('Bookings after probe: '.$count);

        return $result === 'inserted' ? self::SUCCESS : self::FAILURE;
    }
}
