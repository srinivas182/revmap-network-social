<?php

declare(strict_types=1);

return [
    'default' => 'reverb',

    'servers' => [
        'reverb' => [
            'host' => '0.0.0.0',
            'port' => (int) env('REVERB_PORT', 8090),
            'path' => '',
            'hostname' => null,
            'options' => ['tls' => []],
            'max_request_size' => 10_000,
            // More than one server shares the news through Redis.
            'scaling' => ['enabled' => (bool) env('REVERB_SCALING', false), 'channel' => 'reverb', 'server' => ['url' => env('REDIS_URL'), 'host' => env('REDIS_HOST', '127.0.0.1'), 'port' => env('REDIS_PORT', '6379'), 'username' => env('REDIS_USERNAME'), 'password' => env('REDIS_PASSWORD'), 'database' => env('REDIS_DB', '0'), 'timeout' => 60]],
            'pulse_ingest_interval' => 15,
            'telescope_ingest_interval' => 15,
        ],
    ],

    'apps' => [
        'provider' => 'config',
        'apps' => [[
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => 'sre',
            'options' => ['host' => env('REVERB_HOST', 'live'), 'port' => (int) env('REVERB_PORT', 8090), 'scheme' => 'http', 'useTLS' => false],
            // Only our own site may listen.
            'allowed_origins' => [parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)],
            'ping_interval' => 60,
            'activity_timeout' => 30,
            'max_connections' => null,
            'max_message_size' => 2_000,
            // Pages only listen. They never speak to each other over this line.
            'accept_client_events_from' => 'none',
        ]],
    ],
];
