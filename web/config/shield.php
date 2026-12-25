<?php

declare(strict_types=1);

return [

    // The virus check (ClamAV) on our own network. Start it with: docker compose --profile virus up -d
    'scanner' => env('SRE_VIRUS_CHECK', 'virus:3310'),

];
