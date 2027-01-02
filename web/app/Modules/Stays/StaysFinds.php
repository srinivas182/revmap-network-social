<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Platform\Find\Found;
use App\Platform\Find\ProvidesFinds;
use App\Platform\Roles\StaffArea;
use Illuminate\Database\Eloquent\Builder;

final readonly class StaysFinds implements ProvidesFinds
{
    public function label(): string
    {
        return 'Stays';
    }

    public function area(): StaffArea
    {
        return StaffArea::Listings;
    }

    public function find(string $words, int $most): array
    {
        $like = '%'.addcslashes($words, '%_\\').'%';

        return array_values(Stay::query()->with('user')->where(fn (Builder $any) => $any->whereLike('title', $like)->orWhereLike('suburb', $like)->orWhereLike('street', $like)->orWhereHas('user', fn ($owner) => $owner->whereLike('name', $like)))
            ->latest('id')->limit($most)->get()->map(fn (Stay $one): Found => new Found($one->name(), implode(' · ', array_filter([$one->suburb, $one->user->name])), "/admin/stays/{$one->id}"))->all());
    }
}
