<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

class HealthController
{
    public function __invoke(): JsonResponse
    {
        $status = [
            'app' => 'ok',
            'mongodb' => $this->mongoStatus(),
            'redis' => $this->redisStatus(),
        ];

        $healthy = ! in_array('down', $status, true);

        return response()->json($status, $healthy ? 200 : 503);
    }

    private function mongoStatus(): string
    {
        try {
            DB::connection('mongodb')->getCollection('_health')->countDocuments([]);

            return 'ok';
        } catch (\Throwable) {
            return 'down';
        }
    }

    private function redisStatus(): string
    {
        try {
            Redis::ping();

            return 'ok';
        } catch (\Throwable) {
            return 'down';
        }
    }
}
