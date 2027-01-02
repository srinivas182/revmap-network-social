<?php

declare(strict_types=1);

namespace App\Modules\Files;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\KeptKeys;
use App\Platform\Support\SpacesStore;
use Illuminate\Filesystem\FilesystemAdapter;

/** The store behind each folder of the server: public photos in one, private papers in the other. */
class FarStores
{
    public const SERVICE = 'do-spaces';

    /** The folder of the server => the name of its boxes on the page of the integration. */
    public const DISKS = ['media' => 'photos', 'local' => 'papers'];

    public function __construct(private readonly Credentials $credentials, private readonly KeptKeys $kept) {}

    /** New files go to the store. */
    public function isOn(): bool
    {
        return $this->credentials->for(self::SERVICE) !== null;
    }

    /** Null when nobody ever connected a store. It also opens while the switch is off, because older files can be only there. */
    public function disk(string $name): ?FilesystemAdapter
    {
        $keys = $this->kept->kept(self::SERVICE);
        $box = self::DISKS[$name] ?? null;

        return $keys === null || $box === null || ($keys["{$box}_bucket"] ?? '') === '' ? null : SpacesStore::disk($keys["{$box}_bucket"], $keys["{$box}_key"] ?? '', $keys["{$box}_secret"] ?? '');
    }
}
