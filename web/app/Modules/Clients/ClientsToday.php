<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Models\User;
use App\Modules\Search\Contracts\HomeMatcher;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Panel;
use App\Platform\Overview\ProvidesPanels;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/** For a buyers agent: which client has new homes, and who has not answered. */
final readonly class ClientsToday implements ProvidesPanels, ProvidesToday
{
    public function __construct(private HomeMatcher $matcher, private Features $features) {}

    public function kpis(User $user, RoleContext $role): array
    {
        $all = $this->clients($user, $role);

        if ($all === null) {
            return [];
        }

        $waiting = Pick::query()->whereIn('brief_id', $all->modelKeys())->whereNull('answer')->count();

        return [
            new Kpi('Clients looking', number_format($all->count()), 'Now', 'plain', '/clients', order: 1),
            new Kpi('New homes that fit', number_format(array_sum(array_column($this->fresh($all), 'value'))), 'Since you looked last', 'good', '/clients', order: 2),
            new Kpi('No answer yet', number_format($waiting), 'Homes you shared', $waiting > 0 ? 'warn' : 'good', '/clients', order: 3),
        ];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        $tasks = [];

        foreach ($this->clients($user, $role) ?? [] as $one) {
            $fresh = count($this->matcher->newer($one->wish, $one->looked_at));
            $fresh === 0 || $tasks[] = new Task("{$fresh} new ".Str::plural('home', $fresh)." for {$one->name}", $this->matcher->words($one->wish), 'Look', "/clients/{$one->id}", 'info', 3);
        }

        return array_slice($tasks, 0, 5);
    }

    public function panels(User $user, RoleContext $role): array
    {
        $all = $this->clients($user, $role);

        if ($all === null) {
            return [];
        }

        $answers = Pick::query()->toBase()->whereIn('brief_id', $all->modelKeys())->selectRaw("coalesce(answer, 'none') as said, count(*) as total")->groupBy('said')->pluck('total', 'said');

        return [
            new Panel('Who has new homes to look at', 'bars', $this->fresh($all), note: 'since you looked last', action: 'My clients', href: '/clients', order: 5),
            new Panel('What your clients say', 'parts', array_map(fn (string $key, string $label): array => ['label' => $label, 'value' => (int) ($answers[$key] ?? 0)], ['yes', 'maybe', 'no', 'none'], ['Like it', 'Maybe', 'Not for them', 'No answer yet']), note: 'about homes you shared', order: 6),
        ];
    }

    /**
     * @param  Collection<int, Brief>  $all
     * @return list<array{label: string, value: int}>
     */
    private function fresh(Collection $all): array
    {
        return array_values($all->map(fn (Brief $one): array => ['label' => $one->name, 'value' => count($this->matcher->newer($one->wish, $one->looked_at))])->all());
    }

    /** @return Collection<int, Brief>|null */
    private function clients(User $user, RoleContext $role): ?Collection
    {
        return $role->role === Role::BuyersAgent && $this->features->enabled('module.clients', $user) ? Brief::query()->where('agent_id', $user->id)->whereIn('status', ['new', 'open'])->orderByDesc('id')->limit(12)->get() : null;
    }
}
