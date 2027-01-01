<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Platform\Roles\StaffArea;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;

/** What waits for a person at SRE: a new home, or a new link of a home that is live. */
final readonly class StaysWork implements ProvidesWork
{
    public function waiting(): array
    {
        return array_values(Stay::query()->where(fn ($query) => $query->where('status', 'waiting')->orWhereNotNull('next_links'))->orderBy('sent_at')->limit(200)->get()
            ->map(fn (Stay $one): WorkItem => new WorkItem("stay.{$one->id}", StaffArea::Listings, $one->status === 'waiting' ? 'A new stay' : 'New link of a stay', $one->name(), $one->status === 'waiting' ? 'May they let it, and is it true?' : 'Does it go to the same owner?', "/admin/stays/{$one->id}", $one->status === 'waiting' ? ($one->sent_at ?? $one->created_at) : $one->updated_at, 24, $one->user_id))->all());
    }
}
