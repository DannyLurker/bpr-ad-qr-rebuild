<?php

namespace App\Providers;

use App\Http\Responses\LoginResponse;
use App\Http\Responses\LogoutResponse;
use App\Http\Responses\RoleRedirectResolver;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\HttpMasterDataClient;
use App\Services\MasterData\MockMasterDataClient;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, TwoFactorLoginResponse::class);

        $this->app->bind(MasterDataClientInterface::class, function (Application $app): MasterDataClientInterface {
            $driver = config('bpr.master_data.driver');

            return match ($driver) {
                'mock' => $app->make(MockMasterDataClient::class),
                'http' => $app->make(HttpMasterDataClient::class),
                default => throw new InvalidArgumentException(sprintf(
                    'Unsupported master data driver [%s]. Expected "mock" or "http".',
                    is_scalar($driver) ? (string) $driver : get_debug_type($driver),
                )),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        RedirectIfAuthenticated::redirectUsing(
            static fn (Request $request): string => app(RoleRedirectResolver::class)->resolve($request),
        );
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(
            fn (): ?Password => app()->isProduction()
                ? Password::min(12)
                    ->mixedCase()
                    ->letters()
                    ->numbers()
                    ->symbols()
                    ->uncompromised()
                : null,
        );
    }
}
