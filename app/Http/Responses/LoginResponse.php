<?php

namespace App\Http\Responses;

use App\Enums\RoleCode;
use App\Models\LobbyDevice;
use App\Models\User;
use App\Services\Kiosk\KioskSessionService;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Symfony\Component\HttpFoundation\Response;

class LoginResponse implements LoginResponseContract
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
            return response()->json(['two_factor' => false]);
        }

        return redirect()->to($this->redirectResolver->resolve($request));
    }

    /**
     * Point the kiosk lock at the session id produced by Fortify's regeneration.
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
