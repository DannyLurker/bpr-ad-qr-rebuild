<?php

namespace App\Http\Controllers\Kiosk;

use App\Enums\TerminationReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\KioskExitRequest;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Kiosk\KioskActivityLogger;
use App\Services\Kiosk\KioskExitCredentialChecker;
use App\Services\Kiosk\KioskSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class KioskExitController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(
        KioskExitRequest $request,
        KioskExitCredentialChecker $credentialChecker,
        KioskSessionService $sessionService,
        KioskActivityLogger $activityLogger,
    ): RedirectResponse {
        $kioskUser = $request->user();
        $device = $kioskUser instanceof User ? $kioskUser->lobbyDevice : null;

        abort_unless($kioskUser instanceof User && $device instanceof LobbyDevice, Response::HTTP_FORBIDDEN);

        $limiterKey = 'kiosk-exit:'.$request->ip();
        $maxAttempts = (int) config('bpr.kiosk.exit_rate_limit_per_minute', 5);

        if (RateLimiter::tooManyAttempts($limiterKey, $maxAttempts)) {
            $activityLogger->exitRejected($request, $kioskUser, $device, 'rate_limited');

            abort(Response::HTTP_TOO_MANY_REQUESTS, 'Terlalu banyak percobaan. Silakan coba kembali satu menit lagi.');
        }

        RateLimiter::hit($limiterKey, 60);

        $admin = $credentialChecker->findActiveAdmin(
            $request->string('email')->toString(),
            $request->string('password')->toString(),
        );

        if (! $admin instanceof User) {
            $activityLogger->exitRejected($request, $kioskUser, $device);

            throw ValidationException::withMessages([
                'email' => ['Kredensial Admin tidak valid atau akun tidak aktif.'],
            ]);
        }

        DB::transaction(function () use ($request, $admin, $device, $sessionService, $activityLogger): void {
            $sessionService->end(
                device: $device,
                reason: TerminationReason::KioskExitModal,
                terminatedBy: $admin,
                sessionId: $request->session()->getId(),
            );

            $activityLogger->exitAuthorized($request, $admin, $device);
        });

        Auth::guard(config('fortify.guard', 'web'))->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Sesi kios telah diakhiri.');
    }
}
