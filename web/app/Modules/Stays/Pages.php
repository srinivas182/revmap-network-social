<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Stays\Contracts\StayPages;
use App\Platform\Features\Features;

final readonly class Pages implements StayPages
{
    public function __construct(private Features $features) {}

    public function all(int $most): array
    {
        if (! $this->features->enabled('module.stays', null)) {
            return [];
        }

        return array_values(Stay::query()->where('status', 'live')->orderBy('id')->limit($most)->get(['id', 'slug', 'updated_at'])->map(fn (Stay $one): array => ["/stays/{$one->slug}", $one->updated_at->toDateString()])->all());
    }
}
