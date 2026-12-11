<?php

namespace App\Providers;

use App\Enums\RoleCode;
use App\Exceptions\KioskLoginRejectedException;
use App\Listeners\AuthActivityAuditListener;
use App\Models\User;
use App\Services\Kiosk\KioskLoginGate;
use Illuminate\Auth\Events\Failed;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configureRouteGuards();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Enforce closed authentication for provisioned, active bank accounts.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $rawEmail = $request->input(Fortify::username());
            $email = is_string($rawEmail) ? Str::lower(trim($rawEmail)) : '';
            $password = $request->input('password');

            $user = $email === ''
                ? null
                : User::withTrashed()->where('email', $email)->first();

            if ($user === null) {
                return $this->rejectLogin($request, 'unknown_user', null, $email);
            }

            $passwordMatches = is_string($password) && Hash::check($password, $user->password);

            if (! $passwordMatches) {
                return $this->rejectLogin($request, 'invalid_credentials', $user, $email);
            }

            if ($user->trashed()) {
                return $this->rejectLogin($request, 'deleted_account', $user, $email);
            }

            if (! $user->is_active) {
                return $this->rejectLogin($request, 'inactive_account', $user, $email);
            }

            if (! $user->role?->code instanceof RoleCode) {
                return $this->rejectLogin($request, 'invalid_credentials', $user, $email);
            }

            if ($user->role->code === RoleCode::LobbyDevice) {
                $request->merge(['remember' => false]);

                $this->ensureKioskLoginAllowed($request, $user);
            }

            return $user;
        });
    }

    /**
     * Reject a kiosk login whose device is missing, inactive, or already locked.
     *
     * @throws ValidationException
     */
    private function ensureKioskLoginAllowed(Request $request, User $user): void
    {
        try {
            app(KioskLoginGate::class)->ensureCanLogin($request, $user);
        } catch (KioskLoginRejectedException $exception) {
            $this->recordFailureContext($request, $exception->reason, $user, $user->email);

            event(new Failed(config('fortify.guard', 'web'), $user, [
                Fortify::username() => $user->email,
            ]));

            throw ValidationException::withMessages([
                Fortify::username() => [$exception->getMessage()],
            ]);
        }
    }

    /**
     * Record why a login failed for the audit listener, without the password.
     */
    private function rejectLogin(Request $request, string $reason, ?User $user, string $email): null
    {
        $this->recordFailureContext($request, $reason, $user, $email);

        return null;
    }

    /**
     * Mirror the failure context onto the request instance the listeners can see.
     */
    private function recordFailureContext(Request $request, string $reason, ?User $user, string $email): void
    {
        // Fortify hands the callback a cloned form request, so mirror the
        // failure context onto the request instance the listeners can see.
        $targets = [$request];

        if (app()->bound('request')) {
            $targets[] = request();
        }

        foreach ($targets as $target) {
            $target->attributes->set(AuthActivityAuditListener::FAILURE_REASON_ATTRIBUTE, $reason);
            $target->attributes->set(AuthActivityAuditListener::FAILURE_USER_ID_ATTRIBUTE, $user?->id);
            $target->attributes->set(AuthActivityAuditListener::FAILURE_EMAIL_ATTRIBUTE, $email);
        }
    }

    /**
     * Limit Fortify account management to active staff accounts.
     *
     * The staff guard must run before password confirmation so a lobby device
     * receives 403 instead of a redirect to the confirm password page.
     */
    private function configureRouteGuards(): void
    {
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if ($route->getName() === 'logout') {
                $middleware = array_values(array_filter(
                    $route->middleware(),
                    static fn (string $middleware): bool => $middleware !== 'lobby.logout',
                ));
                $middleware[] = 'lobby.logout';

                $route->setAction([
                    ...$route->getAction(),
                    'middleware' => $middleware,
                ]);

                continue;
            }

            if (! str_starts_with($route->uri(), 'user/')) {
                continue;
            }

            $middleware = array_values(array_filter(
                $route->middleware(),
                static fn (string $middleware): bool => $middleware !== 'staff.fortify',
            ));

            $passwordConfirmationIndex = array_search('password.confirm', $middleware, true);

            array_splice(
                $middleware,
                $passwordConfirmationIndex === false ? count($middleware) : $passwordConfirmationIndex,
                0,
                ['staff.fortify'],
            );

            $route->setAction([
                ...$route->getAction(),
                'middleware' => $middleware,
            ]);
        }
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/Login', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }
}
