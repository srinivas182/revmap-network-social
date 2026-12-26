<?php

declare(strict_types=1);

namespace App\Modules\Rooms;

use App\Modules\Groups\Contracts\GroupAccounts;
use App\Platform\Roles\StaffArea;
use App\Platform\Work\ProvidesWork;
use App\Platform\Work\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use stdClass;

final class RoomsWork implements ProvidesWork
{
    public function __construct(private readonly GroupAccounts $groups) {}

    public function waiting(): array
    {
        $rows = DB::table('room_reports')->join('room_messages as m', 'm.id', '=', 'message_id')->join('rooms', 'rooms.id', '=', 'm.room_id')->whereNull('decided_at')->orderBy('room_reports.id')->limit(100)->get(['room_reports.id', 'why', 'room_reports.created_at', 'rooms.group_id']);
        $names = $this->groups->named(array_values($rows->pluck('group_id')->map(fn (mixed $id): int => (int) $id)->all()));

        return array_values($rows->map(fn (stdClass $one): WorkItem => new WorkItem("room-report.{$one->id}", StaffArea::Support, 'Reported in a group room', Rooms::WHY[$one->why] ?? 'Something else', $names[(int) $one->group_id] ?? 'A group', '/admin/rooms', CarbonImmutable::parse($one->created_at), 12))->all());
    }
}
