<?php

namespace App\Http\Responses;

use App\Enums\RoleCode;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Kiosk\KioskSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class TwoFactorLoginResponse implements TwoFactorLoginResponseContract
{
    public function __construct(
        private readonly RoleRedirectResolver $redirectResolver,
        private readonly KioskSessionService $kioskSessions,
    ) {}

    /**
     * Create an HTTP response that represents the object.
     *
     * @return Response
     */
    public function toResponse($request)
    {
        $this->rotateKioskSession($request);

        if ($request->wantsJson()) {
            return new JsonResponse('', 204);
        }

        return redirect()->to($this->redirectResolver->resolve($request));
    }

    /**
     * Point the kiosk lock at the session id produced after two factor login.
     */
    private function rotateKioskSession(Request $request): void
    {
        $user = $request->user();

        if (! $user instanceof User || $user->role?->code !== RoleCode::LobbyDevice) {
            return;
        }

        $device = $user->lobbyDevice;

        if ($device instanceof LobbyDevice) {
            $this->kioskSessions->rotateSessionId($device, $request->session()->getId());
        }
    }
}
