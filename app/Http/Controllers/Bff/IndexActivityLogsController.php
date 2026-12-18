<?php

namespace App\Http\Controllers\Bff;

use App\Http\Controllers\Controller;
use App\Http\Requests\Bff\ListActivityLogsRequest;
use App\Models\ActivityLog;
use App\Services\Logs\LogViewerService;
use Illuminate\Http\JsonResponse;

final class IndexActivityLogsController extends Controller
{
    public function __construct(
        private readonly LogViewerService $logService,
    ) {}

    public function __invoke(ListActivityLogsRequest $request): JsonResponse
    {
        $paginator = $this->logService->activityLogs($request->validated());

        return $this->apiPaginated(
            paginator: $paginator,
            transformer: fn (ActivityLog $log): array => $this->present($log),
            message: 'Log aktivitas berhasil dimuat.',
            meta: ['filter_options' => $this->logService->activityFilterOptions()],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function present(ActivityLog $log): array
    {
        $metadata = $this->logService->sanitizeMetadata($log->metadata);
        $description = $metadata['description'] ?? null;

        return [
            'id' => (int) $log->getKey(),
            'action' => $log->action,
            'description' => is_string($description) ? $description : null,
            'actor' => $log->actor === null ? null : [
                'id' => (int) $log->actor->getKey(),
                'name' => $log->actor->name,
                'is_deleted' => $log->actor->trashed(),
                'role_code' => $log->actorRole?->code?->value,
                'role_label' => $log->actorRole?->code?->label(),
            ],
            'device' => $log->lobbyDevice === null ? null : [
                'id' => (int) $log->lobbyDevice->getKey(),
                'device_code' => $log->lobbyDevice->device_code,
                'device_name' => $log->lobbyDevice->device_name,
                'email' => $log->lobbyDevice->user?->email,
                'is_deleted' => $log->lobbyDevice->trashed(),
            ],
            'target_type' => $log->target_type,
            'target_id' => $log->target_id,
            'metadata' => $metadata,
            'user_agent' => $log->user_agent,
            'ip_address' => $log->ip_address,
            'created_at' => $log->created_at->toIso8601String(),
        ];
    }
}
