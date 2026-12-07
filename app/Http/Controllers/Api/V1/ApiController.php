<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** API v1 asosi: yagona javob shakli { "data": ..., "meta": ... } va sahifalash chegarasi. */
abstract class ApiController extends Controller
{
    /**
     * @param  array<string, mixed>  $meta
     */
    protected function respond(mixed $data, int $status = 200, array $meta = []): JsonResponse
    {
        $body = ['data' => $data];

        if ($meta !== []) {
            $body['meta'] = $meta;
        }

        return response()->json($body, $status);
    }

    protected function perPage(Request $request): int
    {
        $max = (int) config('api.max_per_page');

        return max(1, min($max, (int) $request->query('per_page', (string) config('api.per_page'))));
    }
}
