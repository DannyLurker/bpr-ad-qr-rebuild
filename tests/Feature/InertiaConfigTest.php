<?php

// covers: AC-2
test('inertia ssr config reads INERTIA_SSR_ENABLED env toggle cleanly', function (?string $envValue, bool $expected) {
    $previous = getenv('INERTIA_SSR_ENABLED');

    if ($envValue === null) {
        putenv('INERTIA_SSR_ENABLED');
        unset($_ENV['INERTIA_SSR_ENABLED'], $_SERVER['INERTIA_SSR_ENABLED']);
    } else {
        putenv("INERTIA_SSR_ENABLED={$envValue}");
        $_ENV['INERTIA_SSR_ENABLED'] = $envValue;
        $_SERVER['INERTIA_SSR_ENABLED'] = $envValue;
    }

    try {
        /** @var array{ssr: array{enabled: bool}} $loaded */
        $loaded = require config_path('inertia.php');
        expect($loaded['ssr']['enabled'])->toBe($expected);
    } finally {
        if ($previous === false) {
            putenv('INERTIA_SSR_ENABLED');
            unset($_ENV['INERTIA_SSR_ENABLED'], $_SERVER['INERTIA_SSR_ENABLED']);
        } else {
            putenv("INERTIA_SSR_ENABLED={$previous}");
            $_ENV['INERTIA_SSR_ENABLED'] = $previous;
            $_SERVER['INERTIA_SSR_ENABLED'] = $previous;
        }
    }
})->with([
    'unset defaults to true' => [null, true],
    'false string disables ssr' => ['false', false],
    'true string enables ssr' => ['true', true],
]);
