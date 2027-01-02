<?php

declare(strict_types=1);

namespace App\Modules\Files;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\KeptKeys;
use App\Platform\Support\SpacesStore;
use Illuminate\Filesystem\FilesystemAdapter;

/** Two stores at DigitalOcean Spaces. */
final class FarStores implements Stores
{
    public const SERVICE = 'do-spaces';

    public function __construct(private readonly Credentials $credentials, private readonly KeptKeys $kept) {}

    public function isOn(): bool
    {
        return $this->credentials->for(self::SERVICE) !== null;
    }

    public function disk(string $name): ?FilesystemAdapter
    {
        $keys = $this->kept->kept(self::SERVICE);
        $box = self::DISKS[$name] ?? null;

        return $keys === null || $box === null || ($keys["{$box}_bucket"] ?? '') === '' ? null : SpacesStore::disk($keys["{$box}_bucket"], $keys["{$box}_key"] ?? '', $keys["{$box}_secret"] ?? '');
    }
}
