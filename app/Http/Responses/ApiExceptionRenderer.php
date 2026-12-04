<?php

namespace App\Http\Responses;

use App\Enums\ApiErrorCode;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ApiExceptionRenderer
{
    /**
     * HTTP statuses allowed to surface an explicit non-empty domain message.
     *
     * @var list<int>
     */
    private const CUSTOM_MESSAGE_STATUSES = [409, 423, 502, 503];

    public static function shouldHandle(Request $request): bool
    {
        return $request->is('bff/*') && ! $request->header('X-Inertia');
    }

    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! self::shouldHandle($request)) {
            return null;
        }

        // Preserve explicit response exceptions (redirects or pre-built responses).
        if ($e instanceof HttpResponseException) {
            return null;
        }

        if ($e instanceof ValidationException) {
            $code = $e->status === 429
                ? ApiErrorCode::RateLimited
                : ApiErrorCode::ValidationError;

            return ApiEnvelope::error(
                code: $code,
                message: $code->defaultMessage(),
                status: $e->status,
                details: $e->errors(),
                request: $request,
            );
        }

        if ($e instanceof AuthenticationException) {
            return ApiEnvelope::error(
                code: ApiErrorCode::Unauthenticated,
                request: $request,
            );
        }

        if ($e instanceof HttpExceptionInterface) {
            $status = $e->getStatusCode();
            $code = self::mapHttpStatusToCode($status);
            $message = self::resolveHttpExceptionMessage($e, $code, $status);
            $details = $status >= 500 ? self::debugDetails($e) : null;

            return ApiEnvelope::error(
                code: $code,
                message: $message,
                status: $status,
                details: $details,
                headers: self::normalizeHeaders($e->getHeaders()),
                request: $request,
            );
        }

        return ApiEnvelope::error(
            code: ApiErrorCode::InternalError,
            message: ApiErrorCode::InternalError->defaultMessage(),
            status: 500,
            details: self::debugDetails($e),
            request: $request,
        );
    }

    private static function mapHttpStatusToCode(int $status): ApiErrorCode
    {
        return match ($status) {
            400 => ApiErrorCode::BadRequest,
            401 => ApiErrorCode::Unauthenticated,
            403 => ApiErrorCode::Forbidden,
            404 => ApiErrorCode::NotFound,
            405 => ApiErrorCode::MethodNotAllowed,
            409 => ApiErrorCode::Conflict,
            413 => ApiErrorCode::PayloadTooLarge,
            419 => ApiErrorCode::CsrfMismatch,
            422 => ApiErrorCode::ValidationError,
            423 => ApiErrorCode::Locked,
            429 => ApiErrorCode::RateLimited,
            502 => ApiErrorCode::BadGateway,
            503 => ApiErrorCode::ServiceUnavailable,
            504 => ApiErrorCode::GatewayTimeout,
            default => $status >= 500 ? ApiErrorCode::InternalError : ApiErrorCode::BadRequest,
        };
    }

    private static function resolveHttpExceptionMessage(
        HttpExceptionInterface $e,
        ApiErrorCode $code,
        int $status,
    ): string {
        if ($status === 503 && app()->isDownForMaintenance()) {
            return $code->defaultMessage();
        }

        if (in_array($status, self::CUSTOM_MESSAGE_STATUSES, true)) {
            $custom = trim($e->getMessage());
            $frameworkDefault = SymfonyResponse::$statusTexts[$status] ?? '';

            if ($custom !== '' && ($frameworkDefault === '' || strcasecmp($custom, $frameworkDefault) !== 0)) {
                return $custom;
            }
        }

        return $code->defaultMessage();
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function debugDetails(Throwable $e): ?array
    {
        if (! config('app.debug')) {
            return null;
        }

        return [
            'exception' => $e::class,
            'message' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => array_map(
                static fn (array $frame): array => Arr::except($frame, ['args']),
                $e->getTrace(),
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $headers
     * @return array<string, string|array<int, string>>
     */
    private static function normalizeHeaders(array $headers): array
    {
        $normalized = [];

        foreach ($headers as $name => $value) {
            if (is_string($value) || is_int($value) || is_float($value)) {
                $normalized[$name] = (string) $value;
            } elseif (is_array($value)) {
                $normalized[$name] = array_values(array_map(
                    static fn (mixed $item): string => is_scalar($item) ? (string) $item : '',
                    $value,
                ));
            }
        }

        return $normalized;
    }
}
