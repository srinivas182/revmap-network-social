<?php

declare(strict_types=1);

// The live line. Without keys it is off, and pages look for news by themselves every few seconds.
return [
    'default' => env('BROADCAST_CONNECTION', 'null'),

    // Only for a computer where the live line has its own port. On a server it shares the address of the site.
    'public_port' => env('LIVE_PUBLIC_PORT'),

    'connections' => [
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => 'sre',
            'options' => ['host' => env('REVERB_HOST', 'live'), 'port' => (int) env('REVERB_PORT', 8090), 'scheme' => 'http', 'useTLS' => false],
            'client_options' => ['timeout' => 3],
        ],
        'log' => ['driver' => 'log'],
        'null' => ['driver' => 'null'],
    ],
];
