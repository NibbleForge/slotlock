<?php

namespace App\Console\Commands;

use App\Support\BookingLockGuard;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MongoDB\Laravel\Connection;
use Throwable;

class BookingLockProbe extends Command
{
    protected $signature = 'slotlock:probe-booking {--space-id=space-1} {--start=} {--end=} {--force : Wipe probe collections before running (local/testing only)}';

    protected $description = 'Attempt one guarded booking write (spike probe).';

    public function handle(): int
    {
        /** @var Connection $conn */
        $conn = DB::connection('mongodb');
        $guard = new BookingLockGuard($conn);
        $spaceId = (string) $this->option('space-id');
        $start = $this->option('start');
        $end = $this->option('end');

        if ($spaceId === '' || ! $start || ! $end) {
            $this->error('space-id, --start, and --end are required.');

            return self::FAILURE;
        }

        try {
            $startAt = Carbon::parse($start);
            $endAt = Carbon::parse($end);
        } catch (Throwable) {
            $this->error('Invalid --start or --end value.');

            return self::FAILURE;
        }

        if ($startAt >= $endAt) {
            $this->error('--start must be before --end.');

            return self::FAILURE;
        }

        if ($this->option('force')) {
            if (! app()->environment('local', 'testing')) {
                $this->error('Refusing to wipe data outside local/testing.');

                return self::FAILURE;
            }
            $conn->getCollection('bookings')->deleteMany([]);
            $conn->getCollection('space_locks')->deleteMany([]);
        }

        $result = $guard->attempt($spaceId, $startAt, $endAt);

        $this->line('Result: '.$result);
        $count = $conn->table('bookings')->count();
        $this->line('Bookings after probe: '.$count);

        return $result === BookingLockGuard::RESULT_INSERTED ? self::SUCCESS : self::FAILURE;
    }
}
