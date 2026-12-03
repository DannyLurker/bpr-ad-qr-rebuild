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

];
