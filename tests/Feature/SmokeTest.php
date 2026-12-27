<?php

use App\Jobs\SendSmokeEmail;
use App\Mail\SmokeEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

it('smoke route reads mongo and queues an email', function () {
    Queue::fake();

    $this->get('/smoke')->assertOk();

    Queue::assertPushed(SendSmokeEmail::class);
});

it('smoke job sends the smoke email', function () {
    Mail::fake();

    (new SendSmokeEmail())->handle();

    Mail::assertSent(SmokeEmail::class);
});
