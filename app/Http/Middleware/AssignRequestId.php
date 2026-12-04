<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AssignRequestId
{
    public const ATTRIBUTE_KEY = 'request_id';

    public const HEADER_NAME = 'X-Request-Id';

    private const VALID_PATTERN = '/\A[A-Za-z0-9._-]{8,64}\z/';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $requestId = self::resolve($request);

        Log::shareContext([
            'request_id' => $requestId,
        ]);

        return $next($request);
    }

    public static function resolve(?Request $request = null): string
    {
        $existing = $request?->attributes->get(self::ATTRIBUTE_KEY);

        if (is_string($existing) && $existing !== '') {
            return $existing;
        }

        $incoming = $request?->headers->get(self::HEADER_NAME);

        $requestId = is_string($incoming) && preg_match(self::VALID_PATTERN, $incoming) === 1
            ? $incoming
            : (string) Str::uuid();

        $request?->attributes->set(self::ATTRIBUTE_KEY, $requestId);

        return $requestId;
    }
}
