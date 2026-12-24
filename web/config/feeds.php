<?php

declare(strict_types=1);

return [
    // Where the FTP server leaves files from CRMs. Every folder inside is read.
    'folder' => env('FEEDS_FOLDER', storage_path('app/feeds-in')),

    // A long secret that our FTP server sends when it asks who may come in. Empty means nobody.
    'door_key' => env('FEEDS_DOOR_KEY'),
];
