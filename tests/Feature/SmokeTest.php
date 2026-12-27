<?php

use App\Jobs\SendSmokeEmail;
use Tests\TestCase;
use App\Mail\SmokeEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

it('smoke route reads mongo and queues an email', function () {
    /** @var TestCase $this */
    Queue::fake();

    $this->get('/smoke')->assertOk();

    Queue::assertPushed(SendSmokeEmail::class);
});

it('smoke job sends the smoke email', function () {
    /** @var TestCase $this */
    Mail::fake();

    (new SendSmokeEmail())->handle();

    Mail::assertSent(SmokeEmail::class);
});
