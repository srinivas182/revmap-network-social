<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Platform\Find\Found;
use App\Platform\Find\ProvidesFinds;
use App\Platform\Roles\StaffArea;
use Illuminate\Database\Eloquent\Builder;

final readonly class GroupsFinds implements ProvidesFinds
{
    public function label(): string
    {
        return 'Community groups';
    }

    public function area(): StaffArea
    {
        return StaffArea::People;
    }

    public function find(string $words, int $most): array
    {
        $like = '%'.addcslashes($words, '%_\\').'%';

        return array_values(Group::query()->where(fn (Builder $any) => $any->whereLike('name', $like)->orWhereLike('legal_name', $like))
            ->latest('id')->limit($most)->get()->map(fn (Group $one): Found => new Found($one->name, $one->isLive() ? 'Live' : 'Not live', "/admin/groups/{$one->id}"))->all());
    }
}
