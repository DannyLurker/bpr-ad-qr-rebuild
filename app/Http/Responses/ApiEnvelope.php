<?php

namespace App\Http\Responses;

use App\Enums\ApiErrorCode;
use App\Http\Middleware\AssignRequestId;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ApiEnvelope
{
    public const CACHE_CONTROL = 'no-store, private';

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string|array<int, string>>  $headers
     */
    public static function success(
        mixed $data = null,
        ?string $message = null,
        int $status = 200,
        array $meta = [],
        array $headers = [],
        ?Request $request = null,
    ): JsonResponse {
        $requestId = self::requestId($request);

        return self::json(
            payload: [
                'success' => true,
                'message' => $message,
                'data' => $data,
                'meta' => [
                    ...$meta,
                    'request_id' => $requestId,
                ],
            ],
            status: $status,
            requestId: $requestId,
            headers: $headers,
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string|array<int, string>>  $headers
     */
    public static function created(
        mixed $data = null,
        ?string $message = null,
        array $meta = [],
        array $headers = [],
        ?Request $request = null,
    ): JsonResponse {
        return self::success($data, $message, 201, $meta, $headers, $request);
    }

    /**
     * @param  LengthAwarePaginator<int, mixed>  $paginator
     * @param  array<string, mixed>  $meta
     * @param  array<string, string|array<int, string>>  $headers
     */
    public static function paginated(
        LengthAwarePaginator $paginator,
        ?callable $transformer = null,
        ?string $message = null,
        array $meta = [],
        array $headers = [],
        ?Request $request = null,
    ): JsonResponse {
        $items = array_values($paginator->items());

        if ($transformer !== null) {
            $items = array_map($transformer, $items);
        }

        $requestId = self::requestId($request);

        return self::json(
            payload: [
                'success' => true,
                'message' => $message,
                'data' => $items,
                'meta' => [
                    ...$meta,
                    'pagination' => [
                        'current_page' => (int) $paginator->currentPage(),
                        'per_page' => (int) $paginator->perPage(),
                        'total' => (int) $paginator->total(),
                        'last_page' => (int) $paginator->lastPage(),
                    ],
                    'request_id' => $requestId,
                ],
            ],
            status: 200,
            requestId: $requestId,
            headers: $headers,
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, string|array<int, string>>  $headers
     */
    public static function error(
        ApiErrorCode $code,
        ?string $message = null,
        ?int $status = null,
        mixed $details = null,
        array $meta = [],
        array $headers = [],
        ?Request $request = null,
    ): JsonResponse {
        $requestId = self::requestId($request);

        return self::json(
            payload: [
                'success' => false,
                'message' => $message ?? $code->defaultMessage(),
                'error' => [
                    'code' => $code->value,
                    'details' => self::normalizeErrorDetails($details),
                ],
                'meta' => [
                    ...$meta,
                    'request_id' => $requestId,
                ],
            ],
            status: $status ?? $code->defaultStatus(),
            requestId: $requestId,
            headers: $headers,
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function normalizeErrorDetails(mixed $details): ?array
    {
        if ($details === null) {
            return null;
        }

        if (is_object($details)) {
            $details = get_object_vars($details);
        } elseif (! is_array($details)) {
            return ['value' => $details];
        }

        if ($details === []) {
            return null;
        }

        if (array_is_list($details)) {
            return ['errors' => $details];
        }

        $normalized = [];

        foreach ($details as $key => $value) {
            $normalized[(string) $key] = $value;
        }

        return $normalized;
    }

    public static function requestId(?Request $request = null): string
    {
        if ($request === null && app()->bound('request')) {
            $request = request();
        }

        return AssignRequestId::resolve($request);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string|array<int, string>>  $headers
     */
    private static function json(
        array $payload,
        int $status,
        string $requestId,
        array $headers,
    ): JsonResponse {
        $response = response()->json($payload, $status, $headers);

        $response->headers->set('Cache-Control', self::CACHE_CONTROL);
        $response->headers->set(AssignRequestId::HEADER_NAME, $requestId);

        return $response;
    }
}
