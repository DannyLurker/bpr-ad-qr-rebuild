<?php

use Symfony\Component\Process\Process;

use function Pest\Laravel\withServerVariables;

// covers: AC-5, AC-8
test('trusted proxy resolves forwarded client ip, https scheme, and port', function () {
    config()->set('trustedproxy.proxies', ['10.250.0.0/16']);

    $response = withServerVariables([
        'REMOTE_ADDR' => '10.250.0.2',
        'HTTP_X_FORWARDED_FOR' => '192.168.10.55',
        'HTTP_X_FORWARDED_PROTO' => 'https',
        'HTTP_X_FORWARDED_PORT' => '8443',
    ])->get('/up');

    $response->assertOk();
    expect(request()->ip())->toBe('192.168.10.55');
    expect(request()->isSecure())->toBeTrue();
    expect(request()->getPort())->toBe(8443);
    expect(url('/up'))->toStartWith('https://');
});

// covers: AC-5
test('trusted proxy resolves client ip across multiple trusted hops', function () {
    config()->set('trustedproxy.proxies', ['10.250.0.0/16']);

    $response = withServerVariables([
        'REMOTE_ADDR' => '10.250.0.2',
        'HTTP_X_FORWARDED_FOR' => '192.168.10.55, 10.250.0.9',
        'HTTP_X_FORWARDED_PROTO' => 'https',
    ])->get('/up');

    $response->assertOk();
    expect(request()->ip())->toBe('192.168.10.55');
});

// covers: AC-5
test('untrusted proxy ignores forwarded client ip and https scheme', function () {
    config()->set('trustedproxy.proxies', ['10.250.0.2']);

    $response = withServerVariables([
        'REMOTE_ADDR' => '203.0.113.9',
        'HTTP_X_FORWARDED_FOR' => '192.168.10.55',
        'HTTP_X_FORWARDED_PROTO' => 'https',
    ])->get('/up');

    $response->assertOk();
    expect(request()->ip())->toBe('203.0.113.9');
    expect(request()->isSecure())->toBeFalse();
});

// covers: AC-5
test('trusted proxy ignores untrusted forwarded host, prefix, standard forwarded, and elb headers', function () {
    config()->set('trustedproxy.proxies', ['10.250.0.2']);

    $response = withServerVariables([
        'REMOTE_ADDR' => '10.250.0.2',
        'HTTP_X_FORWARDED_HOST' => 'evil.example',
        'HTTP_X_FORWARDED_PREFIX' => '/spoofed',
        'HTTP_FORWARDED' => 'for=198.51.100.77;proto=https;host=evil.example',
        'HTTP_X_FORWARDED_AWS_ELB' => '198.51.100.88',
    ])->get('http://bpr.internal/up');

    $response->assertOk();
    expect(request()->getHost())->toBe('bpr.internal');
    expect(request()->ip())->toBe('10.250.0.2');
    expect(request()->isSecure())->toBeFalse();
});

// covers: AC-5
test('null trusted proxies leaves direct client ip untouched', function () {
    config()->set('trustedproxy.proxies', null);

    $response = withServerVariables([
        'REMOTE_ADDR' => '192.168.10.20',
        'HTTP_X_FORWARDED_FOR' => '10.0.0.9',
        'HTTP_X_FORWARDED_PROTO' => 'https',
    ])->get('/up');

    $response->assertOk();
    expect(request()->ip())->toBe('192.168.10.20');
    expect(request()->isSecure())->toBeFalse();
});

// covers: AC-5
test('trustedproxy config parses unset, false, empty, wildcard, and cidr list values cleanly', function (?string $envValue, array|string|null $expected) {
    $previous = getenv('TRUSTED_PROXIES');

    if ($envValue === null) {
        putenv('TRUSTED_PROXIES');
        unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
    } else {
        putenv("TRUSTED_PROXIES={$envValue}");
        $_ENV['TRUSTED_PROXIES'] = $envValue;
        $_SERVER['TRUSTED_PROXIES'] = $envValue;
    }

    try {
        /** @var array{proxies: array<int, string>|string|null} $loaded */
        $loaded = require config_path('trustedproxy.php');
        expect($loaded['proxies'])->toBe($expected);
    } finally {
        if ($previous === false) {
            putenv('TRUSTED_PROXIES');
            unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
        } else {
            putenv("TRUSTED_PROXIES={$previous}");
            $_ENV['TRUSTED_PROXIES'] = $previous;
            $_SERVER['TRUSTED_PROXIES'] = $previous;
        }
    }
})->with([
    'unset env' => [null, null],
    'boolean false string' => ['false', null],
    'empty string' => ['', null],
    'whitespace only' => ['   ', null],
    'wildcard' => ['*', '*'],
    'comma separated cidrs' => ['172.28.0.0/24, 10.250.0.0/16 ,', ['172.28.0.0/24', '10.250.0.0/16']],
]);

// covers: AC-5
test('config:cache preserves trustedproxy configuration without closure serialization errors', function () {
    $cachedConfigPath = base_path('bootstrap/cache/config.php');

    try {
        $process = new Process([PHP_BINARY, 'artisan', 'config:cache'], base_path(), [
            'TRUSTED_PROXIES' => '172.28.0.0/24',
        ]);
        $process->mustRun();

        expect(file_exists($cachedConfigPath))->toBeTrue();

        /** @var array{trustedproxy: array{proxies: array<int, string>|string|null}} $cachedConfig */
        $cachedConfig = require $cachedConfigPath;
        expect($cachedConfig['trustedproxy']['proxies'])->toBe(['172.28.0.0/24']);

        config()->set('trustedproxy', $cachedConfig['trustedproxy']);

        withServerVariables([
            'REMOTE_ADDR' => '172.28.0.3',
            'HTTP_X_FORWARDED_FOR' => '192.168.10.55',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ])->get('/up')->assertOk();

        expect(request()->ip())->toBe('192.168.10.55');
        expect(request()->isSecure())->toBeTrue();
    } finally {
        (new Process([PHP_BINARY, 'artisan', 'config:clear'], base_path()))->run();
    }
});
