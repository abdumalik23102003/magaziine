<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class HealthController extends ApiController
{
    public function __invoke(): JsonResponse
    {
        try {
            DB::connection()->getPdo();
            $database = true;
        } catch (Throwable) {
            $database = false;
        }

        return $this->respond(['status' => $database ? 'ok' : 'degraded', 'version' => 'v1', 'database' => $database, 'time' => now()->toIso8601String()], $database ? 200 : 503);
    }
}
