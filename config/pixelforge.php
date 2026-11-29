<?php

return [

    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),

    'api_key' => env('PIXELFORGE_API_KEY'),

    'webhook_secret' => env('PIXELFORGE_WEBHOOK_SECRET'),

    // Basis points on top of the provider cost: 2500 is the brief's 25%.
    'markup_bps' => (int) env('PIXELFORGE_MARKUP_BPS', 2500),

    // Seconds a signed webhook stays valid, matching the docs example.
    'webhook_tolerance' => 300,

    // Stay under the provider's 60 requests per minute so retries have room.
    'requests_per_minute' => 50,

    // Behind a TLS-terminating load balancer (Laravel Cloud), trust its forwarded headers so redirects and
    // URLs stay on https: TRUSTED_PROXIES=*. Leave unset wherever the app is reachable directly.
    'trusted_proxies' => env('TRUSTED_PROXIES'),

    'admin_emails' => array_values(array_filter(array_map(
        trim(...),
        explode(',', (string) env('ADMIN_EMAILS', '')),
    ))),

];
