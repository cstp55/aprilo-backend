<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Aprilo Platform Control Plane — Asymmetric Licence Signing (Ed25519)
    |--------------------------------------------------------------------------
    | Private signing keys MUST remain strictly in the Control Plane environment
    | and must NEVER be distributed to shared/dedicated application deployments.
    */
    'signing' => [
        'kid' => env('PLATFORM_LICENCE_SIGNING_KID', 'aprilo-cp-ed25519-v1'),
        'private_key_b64' => env('PLATFORM_LICENCE_PRIVATE_KEY_B64'),
        'public_key_b64' => env('PLATFORM_LICENCE_PUBLIC_KEY_B64'),
        'additional_public_keys' => [
            // Historical kid => base64url(public_key) entries for zero-downtime key rotation
        ],
    ],

    'defaults' => [
        'grace_hours' => (int) env('PLATFORM_LICENCE_GRACE_HOURS', 72),
        'snapshot_ttl_hours' => (int) env('PLATFORM_LICENCE_SNAPSHOT_TTL_HOURS', 168),
        'tenant_code_prefix' => 'TEN-',
        'deployment_code_prefix' => 'DEP-',
    ],

    'service_tokens' => [
        // Comma-separated or single shared service token for machine-to-machine deployment pulls
        'dineflow_pull_token' => env('PLATFORM_DINEFLOW_SERVICE_TOKEN'),
    ],
];
