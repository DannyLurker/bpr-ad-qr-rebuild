<?php

namespace App\Http\Concerns;

use App\Enums\ApiErrorCode;
use App\Http\Responses\ApiEnvelope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

trait ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string|array<int, string>>  $headers
     */
    protected function apiSuccess(
        mixed $data = null,
        ?string $message = null,
        int $status = 200,
        array $meta = [],
        array $headers = [],
    ): JsonResponse {
        return ApiEnvelope::success($data, $message, $status, $meta, $headers);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string|array<int, string>>  $headers
     */
    protected function apiCreated(
        mixed $data = null,
        ?string $message = null,
        array $meta = [],
        array $headers = [],
    ): JsonResponse {
        return ApiEnvelope::created($data, $message, $meta, $headers);
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $paginator
     * @param  array<string, mixed>  $meta
     * @param  array<string, string|array<int, string>>  $headers
     */
    protected function apiPaginated(
        LengthAwarePaginator $paginator,
        ?callable $transformer = null,
        ?string $message = null,
        array $meta = [],
        array $headers = [],
    ): JsonResponse {
        return ApiEnvelope::paginated($paginator, $transformer, $message, $meta, $headers);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string|array<int, string>>  $headers
     */
    protected function apiError(
        ApiErrorCode $code,
        ?string $message = null,
        ?int $status = null,
        mixed $details = null,
        array $meta = [],
        array $headers = [],
    ): JsonResponse {
        return ApiEnvelope::error($code, $message, $status, $details, $meta, $headers);
    }
}
