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
    | Probe Hold Time
    |--------------------------------------------------------------------------
    |
    | Milliseconds to hold between the overlap check and the insert during
    | probe runs. Set above zero to simulate slow writes in tests.
    |
    */
    'probe_hold_ms' => (int) env('SLOTLOCK_PROBE_HOLD_MS', 0),
];
