<?php

use App\Mail\SmokeEmail;
use Illuminate\Support\Facades\Mail;

it('smoke route reads mongo and queues an email', function () {
    Mail::fake();

    $this->get('/smoke')->assertOk();

    Mail::assertSent(SmokeEmail::class);
});
