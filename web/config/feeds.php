<?php

declare(strict_types=1);

return [
    // Where the FTP server leaves files from CRMs. Every folder inside is read.
    'folder' => env('FEEDS_FOLDER', storage_path('app/feeds-in')),
];
