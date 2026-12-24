<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\StaffArea;
use App\Platform\Work\SecondPerson;
use Illuminate\Support\Facades\DB;

final class TwoPeople implements SecondPerson
{
    public function __construct(private readonly Features $features, private readonly Audit $audit) {}

    public function isNeeded(User $by, StaffArea $area): bool
    {
        return $this->features->audience('control.second-person') !== Audience::Off && WorkList::staff()->contains(fn (User $one): bool => $one->id !== $by->id && ($one->staff_areas === null || in_array($area->value, $one->staff_areas, true)));
    }

    public function ask(User $by, StaffArea $area, string $action, array $data, string $title, string $detail, string $reason): void
    {
        DB::transaction(function () use ($by, $area, $action, $data, $title, $detail, $reason): void {
            // The same person asking the same thing again replaces the first.
            Change::query()->where(['action' => $action, 'asked_by' => $by->id, 'title' => $title, 'status' => 'waiting'])->update(['status' => 'taken-back']);
            $change = Change::query()->create(['action' => $action, 'area' => $area, 'data' => $data, 'title' => $title, 'detail' => $detail, 'reason' => $reason, 'asked_by' => $by->id]);
            $this->audit->record('change.asked', "change:{$change->id}", after: ['what' => $title], reason: $reason);
        });
    }
}
