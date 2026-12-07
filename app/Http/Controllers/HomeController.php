<?php

namespace App\Http\Controllers;

use App\Http\Responses\RoleRedirectResolver;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __construct(private readonly RoleRedirectResolver $redirects) {}

    /**
     * Redirect the caller to the workspace matching their session state.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->route('login');
        }

        if ($user->must_change_password) {
            return redirect()->to(RoleRedirectResolver::FORCE_PASSWORD_CHANGE_PATH);
        }

        return redirect()->to($this->redirects->homeFor($user));
    }
}
