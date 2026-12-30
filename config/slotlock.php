<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Booking Lock Feature Flag
    |--------------------------------------------------------------------------
    |
    | When true, booking attempts acquire a MongoDB lock before writing.
    | When false, bookings are written directly without a lock (probe mode).
    |
    */
    'booking_lock' => env('SLOTLOCK_BOOKING_LOCK', true),

    /*
    |--------------------------------------------------------------------------
    | Lock TTL (seconds)
    |--------------------------------------------------------------------------
    |
    | Maximum age of a lock before it is treated as stale and cleaned up.
    | Set to 0 to disable stale-lock cleanup (not recommended).
    |
    */
    'lock_ttl_seconds' => (int) env('SLOTLOCK_LOCK_TTL_SECONDS', 30),

    /*
    |--------------------------------------------------------------------------
    | Probe Hold Time
    |--------------------------------------------------------------------------
    |
    | Milliseconds to hold between the overlap check and the insert during
    | probe runs. Set above zero to simulate slow writes in tests.
    |
    */
    'probe_hold_ms' => (int) env('SLOTLOCK_PROBE_HOLD_MS', 0),
];
