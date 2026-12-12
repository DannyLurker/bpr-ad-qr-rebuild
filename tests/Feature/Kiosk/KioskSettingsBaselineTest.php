<?php

use App\Enums\ApiErrorCode;
use App\Models\Setting;
use Database\Seeders\SettingSeeder;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\Yaml\Yaml;

use function Pest\Laravel\seed;

// covers: AC-14
test('the pin attempt baseline is five in the model, factory, and seeder while the old migration keeps three', function () {
    $current = Setting::current();

    expect($current->pin_max_failed_attempts)->toBe(5)
        ->and($current->pin_lockout_minutes)->toBe(15)
        ->and($current->kiosk_idle_timeout_seconds)->toBe(120);

    $factoryDefaults = Setting::factory()->make();

    expect($factoryDefaults->pin_max_failed_attempts)->toBe(5)
        ->and($factoryDefaults->pin_lockout_minutes)->toBe(15)
        ->and($factoryDefaults->kiosk_idle_timeout_seconds)->toBe(120);

    DB::table('settings')->delete();
    seed(SettingSeeder::class);

    expect(Setting::query()->sole()->pin_max_failed_attempts)->toBe(5);

    $historicalMigration = File::get(
        database_path('migrations/2026_12_03_000003_create_settings_table.php'),
    );

    expect($historicalMigration)->toContain('pin_max_failed_attempts')
        ->toContain('default(3)');
});

// covers: AC-14
test('the settings data migration moves the historical three to five and reverses cleanly', function () {
    $migration = require database_path(
        'migrations/2026_12_12_143444_update_settings_pin_max_failed_attempts_baseline.php',
    );

    Setting::factory()->create(['pin_max_failed_attempts' => 3]);

    $migration->up();

    expect(Setting::query()->findOrFail(1)->pin_max_failed_attempts)->toBe(5);

    $migration->down();

    expect(Setting::query()->findOrFail(1)->pin_max_failed_attempts)->toBe(3);
});

// covers: AC-14
test('the settings data migration preserves an operator chosen attempt limit', function () {
    $migration = require database_path(
        'migrations/2026_12_12_143444_update_settings_pin_max_failed_attempts_baseline.php',
    );

    Setting::factory()->create(['pin_max_failed_attempts' => 7]);

    $migration->up();

    expect(Setting::query()->findOrFail(1)->pin_max_failed_attempts)->toBe(7);

    $migration->down();

    expect(Setting::query()->findOrFail(1)->pin_max_failed_attempts)->toBe(7);
});

// covers: AC-14
test('the kiosk pin limiter defaults to ten per minute, follows config, and is keyed by ip', function () {
    expect(config('bpr.kiosk.pin_rate_limit_per_minute'))->toBe(10);

    expect(File::get(base_path('.env.example')))
        ->toContain('KIOSK_PIN_RATE_LIMIT_PER_MINUTE=10')
        ->and(File::get(base_path('.env.docker.example')))
        ->toContain('KIOSK_PIN_RATE_LIMIT_PER_MINUTE=10');

    $limiter = RateLimiter::limiter('kiosk-pin');

    expect($limiter)->toBeCallable();

    $request = Request::create(
        uri: '/bff/kiosk/pin',
        method: 'POST',
        server: ['REMOTE_ADDR' => '203.0.113.7'],
    );

    $limit = $limiter($request);

    expect($limit)->toBeInstanceOf(Limit::class)
        ->and($limit->maxAttempts)->toBe(10)
        ->and($limit->decaySeconds)->toBe(60)
        ->and($limit->key)->toBe('203.0.113.7');

    config()->set('bpr.kiosk.pin_rate_limit_per_minute', 2);

    $configuredLimit = $limiter($request);

    expect($configuredLimit->maxAttempts)->toBe(2);

    $otherRequest = Request::create(
        uri: '/bff/kiosk/pin',
        method: 'POST',
        server: ['REMOTE_ADDR' => '203.0.113.8'],
    );

    expect($limiter($otherRequest)->key)->toBe('203.0.113.8')
        ->not->toBe($limit->key);
});

// covers: AC-9, AC-14
test('the kiosk session expired error code is a 409 contract shared by the PHP enum and clients', function () {
    $code = ApiErrorCode::KioskSessionExpired;

    expect($code->value)->toBe('KIOSK_SESSION_EXPIRED')
        ->and($code->defaultStatus())->toBe(409)
        ->and($code->defaultMessage())->toBe('Sesi kios telah berakhir. Silakan mulai kembali.');

    /** @var array<string, mixed> $spec */
    $spec = Yaml::parseFile(base_path('openapi/openapi.yaml'));

    /** @var list<string> $enum */
    $enum = $spec['components']['schemas']['ApiErrorCode']['enum'] ?? [];

    expect($enum)->toContain('KIOSK_SESSION_EXPIRED');

    expect(File::get(resource_path('js/lib/apiClient.ts')))
        ->toContain("'KIOSK_SESSION_EXPIRED'")
        ->and(File::get(resource_path('js/types/open-api.d.ts')))
        ->toContain('"KIOSK_SESSION_EXPIRED"');
});
