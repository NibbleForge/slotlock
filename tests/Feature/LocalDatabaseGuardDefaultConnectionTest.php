<?php

use App\Support\LocalDatabaseGuard;
use Tests\TestCase;

it('allows the default connection when it is a safe local MongoDB configuration', function (): void {
    /** @var TestCase $this */
    $guard = new LocalDatabaseGuard;

    $guard->assertDefaultConnectionAllowed();
})->throwsNoExceptions();
