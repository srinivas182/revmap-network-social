<?php

declare(strict_types=1);

return [
    // DigitalOcean Spaces in Sydney. Only a test on a developer's computer uses another address.
    'spaces' => env('SPACES_ENDPOINT', 'https://syd1.digitaloceanspaces.com'),
    'spaces-path-style' => (bool) env('SPACES_PATH_STYLE', false),
];
