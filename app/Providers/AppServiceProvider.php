<?php

namespace App\Providers;

use App\Http\Responses\LoginResponse;
use App\Http\Responses\LogoutResponse;
use App\Http\Responses\RoleRedirectResolver;
use App\Http\Responses\TwoFactorLoginResponse;
use App\Services\Diagnostics\Contracts\PrinterProbeInterface;
use App\Services\Diagnostics\TcpPrinterProbe;
use App\Services\Kiosk\Printing\Contracts\PrinterConnectorFactoryInterface;
use App\Services\Kiosk\Printing\Mike42ReceiptPrinter;
use App\Services\Kiosk\Printing\NetworkPrinterConnectorFactory;
use App\Services\Kiosk\Printing\ReceiptPrinterInterface;
use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\HttpMasterDataClient;
use App\Services\MasterData\MockMasterDataClient;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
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

        $this->app->bind(PrinterConnectorFactoryInterface::class, NetworkPrinterConnectorFactory::class);
        $this->app->bind(PrinterProbeInterface::class, TcpPrinterProbe::class);
        $this->app->singleton(ReceiptPrinterInterface::class, Mike42ReceiptPrinter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();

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

    /**
     * Configure the named kiosk rate limiters.
     *
     * The PIN limiter is keyed by IP so one lobby device account cannot spend a
     * shared budget across terminals, while the default BFF throttle stays in place.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('kiosk-pin', static function (Request $request): Limit {
            $limit = (int) config('bpr.kiosk.pin_rate_limit_per_minute');

            return Limit::perMinute($limit)->by($request->ip());
        });
    }
}
