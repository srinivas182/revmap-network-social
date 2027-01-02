<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Platform\Find\Found;
use App\Platform\Find\ProvidesFinds;
use App\Platform\Roles\StaffArea;
use Illuminate\Database\Eloquent\Builder;

final readonly class InboxFinds implements ProvidesFinds
{
    public function label(): string
    {
        return 'Help desk';
    }

    public function area(): StaffArea
    {
        return StaffArea::Support;
    }

    public function find(string $words, int $most): array
    {
        $like = '%'.addcslashes($words, '%_\\').'%';

        return array_values(Thread::query()->where('kind', 'support')->where(fn (Builder $any) => $any->whereLike('name', $like)->orWhereLike('about', $like)->orWhereLike('guest_email', $like))
            ->latest('last_at')->limit($most)->get()->map(fn (Thread $one): Found => new Found($one->about, $one->name.' · '.($one->closed_at !== null ? 'Done' : ($one->waits_since !== null ? 'Waits for SRE' : 'Answered')), "/admin/support/{$one->id}"))->all());
    }
}
