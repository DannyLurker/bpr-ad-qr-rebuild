<?php

namespace App\Providers;

use App\Services\MasterData\Contracts\MasterDataClientInterface;
use App\Services\MasterData\HttpMasterDataClient;
use App\Services\MasterData\MockMasterDataClient;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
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

        Password::defaults(fn (): ?Password => app()->isProduction()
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
