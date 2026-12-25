<?php

declare(strict_types=1);

return [
    // 32 random bytes in base64. Make one with: php artisan platform:backup-key
    'key' => env('BACKUP_KEY'),

    // Disks from config/filesystems.php. Production uses "backups,backups-offsite".
    'disks' => array_values(array_filter(array_map(trim(...), explode(',', (string) env('BACKUP_DISKS', 'backups'))))),

    // Photos and private files go here a second time. Production uses "backups-offsite". Empty is off.
    'files' => env('BACKUP_FILES_DISK'),
];
