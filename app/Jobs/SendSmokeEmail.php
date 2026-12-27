<?php

namespace App\Jobs;

use App\Mail\SmokeEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class SendSmokeEmail implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Mail::to(config('mail.from.address'))->send(new SmokeEmail());
    }
}
