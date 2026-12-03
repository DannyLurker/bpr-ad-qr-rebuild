<?php
use function Pest\Laravel\withServerVariables;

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
});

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

test('trusted proxy ignores untrusted forwarded host header', function () {
    config()->set('trustedproxy.proxies', ['10.250.0.2']);

    $response = withServerVariables([
        'REMOTE_ADDR' => '10.250.0.2',
        'HTTP_X_FORWARDED_HOST' => 'evil.example',
    ])->get('http://bpr.internal/up');

    $response->assertOk();
    expect(request()->getHost())->toBe('bpr.internal');
});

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
