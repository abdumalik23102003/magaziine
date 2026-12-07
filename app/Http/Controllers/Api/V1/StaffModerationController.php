<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Catalog\ModerationQueueService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Moderatsiya navbati: tekshiruvdagi mahsulot va postlar, tasdiqlash va rad etish. */
class StaffModerationController extends ApiController
{
    public function __construct(private ModerationQueueService $queue) {}

    public function index(Request $request): JsonResponse
    {
        return $this->respond($this->queue->pending($request->user())->map(fn (array $item): array => [
            ...$item,
            'updated_at' => $item['updated_at']?->toIso8601String(),
        ])->values());
    }

    public function approve(Request $request, string $type, int $id): JsonResponse
    {
        $this->queue->approve($this->type($type), $id, $request->user());

        return $this->respond(['approved' => true]);
    }

    public function reject(Request $request, string $type, int $id): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        $this->queue->reject($this->type($type), $id, $request->user(), $data['reason']);

        return $this->respond(['rejected' => true]);
    }

    private function type(string $type): string
    {
        abort_unless(in_array($type, ['product', 'post'], true), 404);

        return $type;
    }
}
