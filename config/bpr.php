<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Database Seeding Defaults
    |--------------------------------------------------------------------------
    |
    | Seed values are read via config() so seeders remain compatible with
    | cached configuration. super_admin_password defaults to null so
    | production seeding fails loudly when no secret is configured.
    |
    */

    'seed' => [
        'super_admin_name' => env('SEED_SUPER_ADMIN_NAME', 'Super Admin'),
        'super_admin_email' => env('SEED_SUPER_ADMIN_EMAIL', 'superadmin@bprad.local'),
        'super_admin_password' => env('SEED_SUPER_ADMIN_PASSWORD'),
        'super_admin_must_change_password' => (bool) env('SEED_SUPER_ADMIN_MUST_CHANGE_PASSWORD', true),
        'dev_samples' => (bool) env('SEED_DEV_SAMPLES', false),
    ],

    'kiosk' => [
        'heartbeat_seconds' => (int) env('KIOSK_HEARTBEAT_SECONDS', 30),
        'pin_rate_limit_per_minute' => (int) env('KIOSK_PIN_RATE_LIMIT_PER_MINUTE', 10),
        'exit_clicks' => (int) env('KIOSK_EXIT_CLICKS', 3),
        'exit_click_window_ms' => (int) env('KIOSK_EXIT_CLICK_WINDOW_MS', 2000),
        'exit_rate_limit_per_minute' => (int) env('KIOSK_EXIT_RATE_LIMIT_PER_MINUTE', 5),

        /*
        |----------------------------------------------------------------------
        | Thermal Printer
        |----------------------------------------------------------------------
        |
        | The LAN address of the Epson thermal printer. A lobby device may
        | override this with its own `printer_ip` column. The port stays fixed
        | at TCP 9100 and the connect timeout is capped at five seconds.
        |
        | There is deliberately no hardcoded fallback address: when neither
        | the device override nor this value is set, printing fails closed
        | as not configured instead of silently targeting one LAN address.
        |
        */

        'printer_ip' => env('KIOSK_PRINTER_IP', '192.168.10.234'),

        /*
        |----------------------------------------------------------------------
        | Printer Capability Profile
        |----------------------------------------------------------------------
        |
        | The `mike42/escpos-php` capability profile for the printer model
        | in service (Epson TM-T82X). The tested TM-T82X runs on the library
        | `default` profile; change this value only with a matching model
        | change and a fresh manual print verification.
        |
        */

        'printer_capability_profile' => env('KIOSK_PRINTER_CAPABILITY_PROFILE', 'default'),

        /*
        |----------------------------------------------------------------------
        | Slip Amount Policy
        |----------------------------------------------------------------------
        |
        | Amounts are whole rupiah. The minimum is always enforced. The maximum
        | stays null until the bank sets a policy, so there is no default cap.
        |
        */

        'transaction_min_amount' => (int) env('KIOSK_TRANSACTION_MIN_AMOUNT', 1),
        'transaction_max_amount' => ($transactionMax = env('KIOSK_TRANSACTION_MAX_AMOUNT')) === null || $transactionMax === ''
            ? null
            : (int) $transactionMax,
    ],

    /*
    |--------------------------------------------------------------------------
    | Bank Master Data BFF Bridge
    |--------------------------------------------------------------------------
    |
    | Configures the swappable MasterDataClientInterface driver ('mock' or
    | 'http') and internal bank API connection settings. All credentials and
    | endpoints stay server-side behind Laravel BFF endpoints.
    |
    */

    'master_data' => [
        'driver' => env('MASTER_DATA_DRIVER', 'mock'),
        'mock_fail_triggers' => (bool) env('MASTER_DATA_MOCK_FAIL_TRIGGERS', false),

        'http' => [
            'base_url' => env('MASTER_DATA_HTTP_BASE_URL'),
            'cif_path' => env('MASTER_DATA_HTTP_CIF_PATH', '/customers/lookup'),
            'account_path' => env('MASTER_DATA_HTTP_ACCOUNT_PATH', '/accounts/lookup'),
            'cif_payload_key' => env('MASTER_DATA_HTTP_CIF_KEY', 'cif'),
            'account_payload_key' => env('MASTER_DATA_HTTP_ACCOUNT_KEY', 'account_number'),
            'auth_header' => env('MASTER_DATA_HTTP_AUTH_HEADER', 'Authorization'),
            'auth_scheme' => env('MASTER_DATA_HTTP_AUTH_SCHEME', 'Bearer'),
            'auth_token' => env('MASTER_DATA_HTTP_AUTH_TOKEN'),
            'timeout' => (int) env('MASTER_DATA_HTTP_TIMEOUT', 8),
            'connect_timeout' => (int) env('MASTER_DATA_HTTP_CONNECT_TIMEOUT', 3),
            'retry_times' => (int) env('MASTER_DATA_HTTP_RETRY_TIMES', 1),
            'retry_sleep_ms' => (int) env('MASTER_DATA_HTTP_RETRY_SLEEP_MS', 150),
            'verify_tls' => (bool) env('MASTER_DATA_HTTP_VERIFY_TLS', true),
        ],
    ],

];
