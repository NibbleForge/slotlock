<?php

namespace Tests\Unit;

use App\Support\BookingLockGuard;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BookingLockGuardTest extends TestCase
{
    public function test_insert_a_booking_when_the_slot_is_free(): void
    {
        DB::connection('mongodb')->getCollection('bookings')->deleteMany([]);
        DB::connection('mongodb')->getCollection('space_locks')->deleteMany([]);

        $guard = new BookingLockGuard(DB::connection('mongodb'));
        $this->assertEquals('inserted', $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')));
        $this->assertEquals(1, DB::connection('mongodb')->table('bookings')->count());
    }

    public function test_rejects_an_overlapping_booking(): void
    {
        DB::connection('mongodb')->getCollection('bookings')->deleteMany([]);
        DB::connection('mongodb')->getCollection('space_locks')->deleteMany([]);

        $guard = new BookingLockGuard(DB::connection('mongodb'));
        $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
        $this->assertEquals('conflict', $guard->attempt('space-1', Carbon::parse('2026-12-29 10:30:00Z'), Carbon::parse('2026-12-29 11:30:00Z')));
        $this->assertEquals(1, DB::connection('mongodb')->table('bookings')->count());
    }

    public function test_allows_non_overlapping_bookings_for_the_same_space(): void
    {
        DB::connection('mongodb')->getCollection('bookings')->deleteMany([]);
        DB::connection('mongodb')->getCollection('space_locks')->deleteMany([]);

        $guard = new BookingLockGuard(DB::connection('mongodb'));
        $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
        $this->assertEquals('inserted', $guard->attempt('space-1', Carbon::parse('2026-12-29 11:00:00Z'), Carbon::parse('2026-12-29 12:00:00Z')));
        $this->assertEquals(2, DB::connection('mongodb')->table('bookings')->count());
    }

    public function test_reports_busy_and_leaves_the_stale_lock_in_place_when_a_stale_lock_exists(): void
    {
        DB::connection('mongodb')->getCollection('bookings')->deleteMany([]);
        DB::connection('mongodb')->getCollection('space_locks')->deleteMany([]);

        DB::connection('mongodb')->getCollection('space_locks')->insertOne([
            '_id' => 'space-1',
            'acquired_at' => new \MongoDB\BSON\UTCDateTime(),
        ]);

        $guard = new BookingLockGuard(DB::connection('mongodb'));
        $this->assertEquals('busy', $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')));
        $this->assertEquals(1, DB::connection('mongodb')->getCollection('space_locks')->countDocuments(['_id' => 'space-1']));
    }

    public function test_releases_the_lock_after_a_stale_lock_is_cleared(): void
    {
        DB::connection('mongodb')->getCollection('bookings')->deleteMany([]);
        DB::connection('mongodb')->getCollection('space_locks')->deleteMany([]);

        DB::connection('mongodb')->getCollection('space_locks')->insertOne([
            '_id' => 'space-1',
            'acquired_at' => new \MongoDB\BSON\UTCDateTime(),
        ]);
        DB::connection('mongodb')->getCollection('space_locks')->deleteOne(['_id' => 'space-1']);

        $guard = new BookingLockGuard(DB::connection('mongodb'));
        $this->assertEquals('inserted', $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')));
        $this->assertEquals(0, DB::connection('mongodb')->getCollection('space_locks')->countDocuments(['_id' => 'space-1']));
    }

    public function test_releases_the_lock_when_the_transaction_throws(): void
    {
        DB::connection('mongodb')->getCollection('bookings')->deleteMany([]);
        DB::connection('mongodb')->getCollection('space_locks')->deleteMany([]);

        $guard = new class (DB::connection('mongodb')) extends \App\Support\BookingLockGuard {
            protected function transactionHook(): void
            {
                throw new \RuntimeException('boom');
            }
        };

        try {
            $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
        } catch (\RuntimeException $e) {
            // expected
        }

        $this->assertEquals(0, DB::connection('mongodb')->getCollection('space_locks')->countDocuments(['_id' => 'space-1']));
        $this->assertEquals('inserted', $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')));
    }
}

it('inserts a booking when the slot is free', function () {
    $guard = new BookingLockGuard(DB::connection('mongodb'));
    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')))->toBe('inserted');
    expect(DB::connection('mongodb')->table('bookings')->count())->toBe(1);
});

it('rejects an overlapping booking', function () {
    $guard = new BookingLockGuard(DB::connection('mongodb'));
    $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 10:30:00Z'), Carbon::parse('2026-12-29 11:30:00Z')))->toBe('conflict');
    expect(DB::connection('mongodb')->table('bookings')->count())->toBe(1);
});

it('allows non-overlapping bookings for the same space', function () {
    $guard = new BookingLockGuard(DB::connection('mongodb'));
    $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 11:00:00Z'), Carbon::parse('2026-12-29 12:00:00Z')))->toBe('inserted');
    expect(DB::connection('mongodb')->table('bookings')->count())->toBe(2);
});

it('reports busy and leaves the stale lock in place when a stale lock exists', function () {
    $guard = new BookingLockGuard(DB::connection('mongodb'));

    DB::connection('mongodb')->getCollection('space_locks')->insertOne([
        '_id' => 'space-1',
        'acquired_at' => new \MongoDB\BSON\UTCDateTime(),
    ]);

    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')))->toBe('busy');
    expect(DB::connection('mongodb')->getCollection('space_locks')->countDocuments(['_id' => 'space-1']))->toBe(1);
});

it('releases the lock after a stale lock is cleared', function () {
    $guard = new BookingLockGuard(DB::connection('mongodb'));

    DB::connection('mongodb')->getCollection('space_locks')->insertOne([
        '_id' => 'space-1',
        'acquired_at' => new \MongoDB\BSON\UTCDateTime(),
    ]);
    DB::connection('mongodb')->getCollection('space_locks')->deleteOne(['_id' => 'space-1']);

    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')))->toBe('inserted');
    expect(DB::connection('mongodb')->getCollection('space_locks')->countDocuments(['_id' => 'space-1']))->toBe(0);
});

it('releases the lock when the transaction throws', function () {
    $guard = new class (DB::connection('mongodb')) extends \App\Support\BookingLockGuard {
        protected function transactionHook(): void
        {
            throw new \RuntimeException('boom');
        }
    };

    try {
        $guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z'));
    } catch (\RuntimeException $e) {
        // expected
    }

    expect(DB::connection('mongodb')->getCollection('space_locks')->countDocuments(['_id' => 'space-1']))->toBe(0);
    expect($guard->attempt('space-1', Carbon::parse('2026-12-29 10:00:00Z'), Carbon::parse('2026-12-29 11:00:00Z')))->toBe('inserted');
});
