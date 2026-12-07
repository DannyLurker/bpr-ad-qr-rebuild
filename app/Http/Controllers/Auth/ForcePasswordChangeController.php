<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForcePasswordChangeRequest;
use App\Http\Responses\RoleRedirectResolver;
use App\Listeners\AuthActivityAuditListener;
use App\Models\User;
use App\Services\Auth\PasswordChangeAuditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class ForcePasswordChangeController extends Controller
{
    public function __construct(
        private readonly RoleRedirectResolver $redirects,
        private readonly PasswordChangeAuditor $auditor,
    ) {}

    /**
     * Show the forced password change page.
     */
    public function edit(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->route('login');
        }

        if (! $user->must_change_password) {
            return redirect()->to($this->redirects->homeFor($user));
        }

        return Inertia::render('auth/ForcePasswordChange', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    /**
     * Replace the temporary password and release the account back to its workspace.
     */
    public function update(ForcePasswordChangeRequest $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return redirect()->route('login');
        }

        if (! $user->must_change_password) {
            return redirect()->to($this->redirects->homeFor($user));
        }

        $user->update([
            'password' => $request->string('password')->toString(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);

        $request->session()->regenerate();

        $this->auditor->record(
            user: $user,
            action: AuthActivityAuditListener::ACTION_PASSWORD_FORCED_CHANGE,
            description: 'Pengguna mengganti kata sandi sementara.',
            request: $request,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kata sandi berhasil diperbarui.']);

        return redirect()->to($this->redirects->homeFor($user));
    }
}
