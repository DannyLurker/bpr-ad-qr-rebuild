<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnsureActiveUser;
use App\Http\Middleware\EnsureLobbyDeviceCanLogout;
use App\Http\Middleware\EnsureLobbyDeviceSession;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureStaffOnlyFortifyAccess;
use App\Http\Middleware\EnsureUserRole;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Responses\ApiExceptionRenderer;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->alias([
            'active' => EnsureActiveUser::class,
            'lobby.lock' => EnsureLobbyDeviceSession::class,
            'lobby.logout' => EnsureLobbyDeviceCanLogout::class,
            'password.changed' => EnsurePasswordChanged::class,
            'role' => EnsureUserRole::class,
            'staff.fortify' => EnsureStaffOnlyFortifyAccess::class,
        ]);

        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: EnsureStaffOnlyFortifyAccess::class,
        );

        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: RequirePassword::class,
        );

        $middleware->web(prepend: [
            AssignRequestId::class,
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            EnsureActiveUser::class,
            EnsurePasswordChanged::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->trustProxies(
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PORT,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(static function (Request $request, Throwable $e): bool {
            if ($request->header('X-Inertia')) {
                return false;
            }

            return $request->is('bff/*') || $request->expectsJson();
        });

        $exceptions->render(static function (Throwable $e, Request $request): ?JsonResponse {
            return ApiExceptionRenderer::render($e, $request);
        });
    })->create();
