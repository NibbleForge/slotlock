<?php

namespace Tests\Unit;

use App\Support\BookingLockGuard;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Laravel\Connection;
use Tests\TestCase;

class BookingLockGuardTest extends TestCase
{
    /** @var Connection */
    private $mongodb;

    protected function setUp(): void
    {
        parent::setUp();

        /** @var Connection $conn */
        $conn = DB::connection('mongodb');
        $this->mongodb = $conn;
    }

    public function test_insert_a_booking_when_the_slot_is_free(): void
    {
        $this->mongodb->getCollection('bookings')->deleteMany([]);
        $this->mongodb->getCollection('space_locks')->deleteMany([]);

        $guard = new BookingLockGuard($this->mongodb);
        $this->assertEquals(BookingLockGuard::RESULT_INSERTED, $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')));
        $this->assertEquals(1, $this->mongodb->table('bookings')->count());
    }

    public function test_rejects_an_overlapping_booking(): void
    {
        $this->mongodb->getCollection('bookings')->deleteMany([]);
        $this->mongodb->getCollection('space_locks')->deleteMany([]);

        $guard = new BookingLockGuard($this->mongodb);
        $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
        $this->assertEquals(BookingLockGuard::RESULT_CONFLICT, $guard->attempt('space-1', Carbon::parse('2026-12-29 10:30:00Z'), Carbon::parse('2026-12-29 11:30:00Z')));
        $this->assertEquals(1, $this->mongodb->table('bookings')->count());
    }

    public function test_allows_non_overlapping_bookings_for_the_same_space(): void
    {
        $this->mongodb->getCollection('bookings')->deleteMany([]);
        $this->mongodb->getCollection('space_locks')->deleteMany([]);

        $guard = new BookingLockGuard($this->mongodb);
        $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
        $this->assertEquals(BookingLockGuard::RESULT_INSERTED, $guard->attempt('space-1', Carbon::parse('2026-12-29 11:00:00Z'), Carbon::parse('2026-12-29 12:00:00Z')));
        $this->assertEquals(2, $this->mongodb->table('bookings')->count());
    }

    public function test_reports_busy_and_leaves_a_fresh_lock_in_place(): void
    {
        $this->mongodb->getCollection('bookings')->deleteMany([]);
        $this->mongodb->getCollection('space_locks')->deleteMany([]);

        $this->mongodb->getCollection('space_locks')->insertOne([
            '_id' => 'space-1',
            'acquired_at' => new UTCDateTime,
        ]);

        $guard = new BookingLockGuard($this->mongodb);
        $this->assertEquals(BookingLockGuard::RESULT_BUSY, $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')));
        $this->assertEquals(1, $this->mongodb->getCollection('space_locks')->countDocuments(['_id' => 'space-1']));
    }

    public function test_clears_a_stale_lock_and_inserts(): void
    {
        $this->mongodb->getCollection('bookings')->deleteMany([]);
        $this->mongodb->getCollection('space_locks')->deleteMany([]);

        $this->mongodb->getCollection('space_locks')->insertOne([
            '_id' => 'space-1',
            'acquired_at' => new UTCDateTime((int) ((microtime(true) - 120) * 1000)),
        ]);

        $guard = new BookingLockGuard($this->mongodb);
        $this->assertEquals(BookingLockGuard::RESULT_INSERTED, $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')));
        $this->assertEquals(0, $this->mongodb->getCollection('space_locks')->countDocuments(['_id' => 'space-1']));
    }

    public function test_inserts_after_a_stale_lock_is_cleared(): void
    {
        $this->mongodb->getCollection('bookings')->deleteMany([]);
        $this->mongodb->getCollection('space_locks')->deleteMany([]);

        $this->mongodb->getCollection('space_locks')->insertOne([
            '_id' => 'space-1',
            'acquired_at' => new UTCDateTime,
        ]);
        $this->mongodb->getCollection('space_locks')->deleteOne(['_id' => 'space-1']);

        $guard = new BookingLockGuard($this->mongodb);
        $this->assertEquals(BookingLockGuard::RESULT_INSERTED, $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')));
        $this->assertEquals(0, $this->mongodb->getCollection('space_locks')->countDocuments(['_id' => 'space-1']));
    }

    public function test_releases_the_lock_when_the_transaction_throws(): void
    {
        $this->mongodb->getCollection('bookings')->deleteMany([]);
        $this->mongodb->getCollection('space_locks')->deleteMany([]);

        $guard = new class($this->mongodb) extends BookingLockGuard
        {
            public bool $shouldThrow = true;

            protected function transactionHook(): void
            {
                if ($this->shouldThrow) {
                    $this->shouldThrow = false;
                    throw new \RuntimeException('boom');
                }
            }
        };

        try {
            $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
        } catch (\RuntimeException $e) {
            // expected
        }

        $this->assertEquals(0, $this->mongodb->getCollection('space_locks')->countDocuments(['_id' => 'space-1']));
        $this->assertEquals(BookingLockGuard::RESULT_INSERTED, $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')));
    }

    public function test_rejects_invalid_booking_window(): void
    {
        $this->mongodb->getCollection('bookings')->deleteMany([]);
        $this->mongodb->getCollection('space_locks')->deleteMany([]);

        $guard = new BookingLockGuard($this->mongodb);

        $this->expectException(\InvalidArgumentException::class);
        $guard->attempt('space-1', Carbon::parse('2026-12-29 11:00:00Z'), Carbon::parse('2026-12-29 10:00:00Z'));
    }

    public function test_does_not_release_someone_elses_lock(): void
    {
        $this->mongodb->getCollection('bookings')->deleteMany([]);
        $this->mongodb->getCollection('space_locks')->deleteMany([]);

        $guard = new class($this->mongodb) extends BookingLockGuard
        {
            public function __construct(private readonly Connection $db)
            {
                parent::__construct($db);
            }

            protected function transactionHook(): void
            {
                // Simulate lock stolen after stale-lock cleanup: replace with another owner.
                $this->db->getCollection('space_locks')->deleteOne(['_id' => 'space-1']);
                $this->db->getCollection('space_locks')->insertOne([
                    '_id' => 'space-1',
                    'owner' => 'other-worker',
                    'acquired_at' => new UTCDateTime,
                ]);
            }
        };

        $this->assertEquals(BookingLockGuard::RESULT_INSERTED, $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')));
        $this->assertEquals(1, $this->mongodb->getCollection('space_locks')->countDocuments(['_id' => 'space-1', 'owner' => 'other-worker']));
    }
}
