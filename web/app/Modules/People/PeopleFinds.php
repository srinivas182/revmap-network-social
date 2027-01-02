<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Platform\Find\Found;
use App\Platform\Find\ProvidesFinds;
use App\Platform\Roles\StaffArea;
use Illuminate\Database\Eloquent\Builder;

final readonly class PeopleFinds implements ProvidesFinds
{
    public function label(): string
    {
        return 'People and agencies';
    }

    public function area(): StaffArea
    {
        return StaffArea::People;
    }

    public function find(string $words, int $most): array
    {
        $like = '%'.addcslashes($words, '%_\\').'%';

        $people = User::query()->stillHere()->where('is_group', false)->where(fn (Builder $any) => $any->whereLike('name', $like)->orWhereLike('email', $like)
            ->orWhereIn('id', Membership::query()->select('user_id')->where('status', '<>', 'ended')->whereIn('agency_id', Agency::query()->select('id')->whereLike('name', $like)))
            // A new agency has no name of its own before SRE says yes. Then only its check knows it.
            ->orWhereIn('id', Membership::query()->select('user_id')->whereIn('id', Check::query()->select('membership_id')->where(fn (Builder $name) => $name->whereLike('business_name', $like)->orWhereLike('trading_name', $like)))))
            ->latest('id')->limit($most)->get();
        $roles = Membership::query()->with('agency')->whereIn('user_id', $people->modelKeys())->where('status', '<>', 'ended')->orderBy('id')->get()->groupBy('user_id');

        return array_values($people->map(function (User $one) use ($roles): Found {
            $mine = $roles->get($one->id, collect());
            $waits = $mine->contains(fn (Membership $role): bool => $role->status === 'waiting');
            $what = $mine->map(fn (Membership $role): string => $role->role->label().($role->agency === null ? '' : ", {$role->agency->name}"))->unique()->implode('. ');

            return new Found($one->name, implode(' · ', array_filter([$waits ? 'Waits for approval' : null, $what, $one->email])), "/admin/people/{$one->id}");
        })->all());
    }
}
