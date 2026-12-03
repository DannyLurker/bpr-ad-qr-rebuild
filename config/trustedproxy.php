<?php

$proxies = env('TRUSTED_PROXIES');

if (is_string($proxies)) {
    $proxies = trim($proxies);

    if ($proxies === '') {
        $proxies = null;
    } elseif ($proxies !== '*') {
        $proxies = array_values(array_filter(
            array_map('trim', explode(',', $proxies)),
            static fn (string $proxy): bool => $proxy !== '',
        ));
    }
} else {
    $proxies = null;
}

return [
    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated IPs/CIDRs (e.g. "172.16.0.0/12,10.0.0.0/8") or "*"
    | when PHP-FPM is strictly reachable only through the Nginx container.
    |
    */
    'proxies' => $proxies,
];
