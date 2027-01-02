<?php

declare(strict_types=1);

namespace App\Modules\Files;

use Illuminate\Filesystem\FilesystemAdapter;

/** The store behind each folder of the server: public photos in one, private papers in the other. */
interface Stores
{
    /** The folder of the server => the name of its boxes on the page of the integration. */
    public const DISKS = ['media' => 'photos', 'local' => 'papers'];

    /** New files go to the store. */
    public function isOn(): bool;

    /** Null when nobody ever connected a store. It also opens while the switch is off, because older files can be only there. */
    public function disk(string $name): ?FilesystemAdapter;
}
