<?php

use App\Http\Controllers\HealthController;
use App\Jobs\SendSmokeEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class);

if (app()->environment('local', 'testing')) {
    Route::get('/smoke', function () {
        DB::connection('mongodb')->table('users')->first();

        SendSmokeEmail::dispatch();

        return response()->json(['status' => 'ok']);
    });
}

Route::get('/', function () {
    return view('welcome');
});

Route::get('/sample', fn () => view('sample'));
