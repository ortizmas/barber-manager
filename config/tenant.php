<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Defaults applied when a company is registered
    |--------------------------------------------------------------------------
    |
    | These values are used by the tenant business actions (`App\Actions\Tenants`)
    | when the corresponding attribute is not informed, so every company starts
    | with a coherent configuration regardless of the entry point.
    |
    */

    'defaults' => [
        'timezone' => env('TENANT_DEFAULT_TIMEZONE', 'America/Sao_Paulo'),
        'currency' => env('TENANT_DEFAULT_CURRENCY', 'BRL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Trial period (in days)
    |--------------------------------------------------------------------------
    |
    | New companies start with a trial period of this length. Set to 0 to
    | register companies without a trial by default.
    |
    */

    'trial_days' => (int) env('TENANT_TRIAL_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | Owner invitation
    |--------------------------------------------------------------------------
    |
    | Length (in days) of the signed invitation link sent to the company owner
    | so they can define their password.
    |
    */

    'invitation' => [
        'expires_days' => (int) env('TENANT_INVITATION_EXPIRES_DAYS', 7),
    ],

];
