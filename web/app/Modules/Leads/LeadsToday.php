<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Panel;
use App\Platform\Overview\ProvidesPanels;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;

/** Who to call first today. */
final class LeadsToday implements ProvidesPanels, ProvidesToday
{
    public function __construct(private readonly Board $board, private readonly Features $features, private readonly Settings $settings) {}

    public function kpis(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($user, $role)) {
            return [];
        }

        $late = $this->board->leads($user)->unanswered()->where('created_at', '<', $this->late())->count();
        $waiting = $this->board->leads($user)->unanswered()->count();
        if ($role->role === Role::Seller && $waiting === 0) {
            return [];
        }

        $days = $this->board->leads($user)->toBase()->where('created_at', '>=', today()->subDays(13))->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $trend = array_map(fn (int $ago): int => (int) ($days[today()->subDays($ago)->toDateString()] ?? 0), range(13, 0));

        return [
            new Kpi('Waiting for you', number_format($waiting), $late === 0 ? 'None is late' : "{$late} late", $late === 0 ? 'good' : 'bad', $late === 0 ? '/enquiries' : '/enquiries?show=late', order: 10),
            new Kpi('New people', number_format(array_sum(array_slice($trend, 7))), 'Enquiries and leads, 7 days', 'plain', '/enquiries', $trend, 11),
        ];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($user, $role)) {
            return [];
        }

        $tasks = [];

        foreach ($this->board->leads($user)->unanswered()->orderByDesc('score')->orderBy('id')->limit(5)->get() as $one) {
            $isLate = $one->created_at->lt($this->late());
            $tasks[] = new Task(($one->phone === null ? 'Write to ' : 'Call ').$one->name, $one->about.($one->reasons === [] ? '' : '. '.array_last($one->reasons)), $one->phone === null ? 'Write' : 'Call', $one->link(), $isLate ? 'bad' : ($one->heat() === 'hot' ? 'warn' : 'info'), $isLate ? 1 : ($one->heat() === 'hot' ? 2 : 4));
        }

        foreach ($this->board->leads($user)->whereNull('ended_at')->whereNotNull('answered_at')->where('remind_at', '<=', now('Australia/Melbourne')->endOfDay()->utc())->where('remind_at', '>', now()->subDays(3))->whereRaw('(reminded_at is null or moved_at < remind_at)')->orderBy('remind_at')->limit(5)->get() as $one) {
            $tasks[] = new Task($one->remind_of ?? "Talk to {$one->name}", "{$one->name}. {$one->about}", 'Open', $one->link(), 'warn', 3);
        }

        return $tasks;
    }

    private function mayUse(User $user, RoleContext $role): bool
    {
        return in_array($role->role, [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser, Role::Seller], true) && $role->can(Permission::Leads) && $this->features->enabled('leads.on', $user);
    }

    private function late(): CarbonImmutable
    {
        return now()->subHours((int) $this->settings->get('leads.late-hours'));
    }

    public function panels(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($user, $role) || $role->role === Role::Seller) {
            return [];
        }

        $stages = Board::stages($this->board->key($user));
        $counts = $this->board->leads($user)->toBase()->where('created_at', '>', now()->subDays(90))->where('list', 'ask')->selectRaw('stage_id, count(*) as total')->groupBy('stage_id')->pluck('total', 'stage_id');

        return [new Panel('Where your enquiries stand', 'bars', array_values($stages->map(fn (Stage $one): array => ['label' => $one->name, 'value' => (int) ($counts[$one->id] ?? 0)])->all()), note: 'last 90 days', action: 'Open enquiries', href: '/enquiries', order: 10)];
    }
}
