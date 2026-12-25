<?php

declare(strict_types=1);

namespace App\Modules\Regions;

use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Regions\ProvidesRegion;
use App\Platform\Regions\Step;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;

/** How ready a region is: what modules count, what people ticked, and how far each agency is. */
final readonly class Progress
{
    private const AGENCIES = 100;

    public function __construct(private ModuleRegistry $modules, private Container $container, private AgencyDirectory $directory) {}

    /** @return list<Step> */
    public function counted(Region $region): array
    {
        $all = [];

        foreach ($this->providers() as $one) {
            array_push($all, ...$one->steps($region->area()));
        }

        usort($all, fn (Step $a, Step $b): int => $a->order <=> $b->order);

        return $all;
    }

    /** @return array{done: int, total: int, must: int} must is how many needed steps are still open */
    public function sum(Region $region): array
    {
        $steps = $this->counted($region);
        $done = count(array_filter($steps, fn (Step $one): bool => $one->isDone())) + count(array_intersect_key(Playbook::STEPS, $region->ticks));
        $must = count(array_filter($steps, fn (Step $one): bool => $one->isMust && ! $one->isDone())) + count(array_filter(array_diff_key(Playbook::STEPS, $region->ticks), fn (array $one): bool => $one[2]));

        return ['done' => $done, 'total' => count($steps) + count(Playbook::STEPS), 'must' => $must];
    }

    /** @return array{headings: list<string>, rows: list<array{id: int, name: string, days: list<string|null>}>, more: int} */
    public function agencies(Region $region): array
    {
        $providers = array_values(array_filter($this->providers(), fn (ProvidesRegion $one): bool => $one->heading() !== null));
        $ids = [];

        foreach ($providers as $one) {
            $ids += $one->agencies($region->area(), null);
        }

        $all = array_keys($ids);
        rsort($all);
        $shown = array_slice($all, 0, self::AGENCIES);
        $names = $this->directory->names($shown);
        $days = array_map(fn (ProvidesRegion $one): array => $shown === [] ? [] : $one->agencies($region->area(), $shown), $providers);

        return [
            'headings' => array_map(fn (ProvidesRegion $one): string => (string) $one->heading(), $providers),
            'rows' => array_map(fn (int $id): array => ['id' => $id, 'name' => $names[$id] ?? 'Agency', 'days' => array_map(fn (array $one): ?string => isset($one[$id]) ? CarbonImmutable::parse($one[$id])->toIso8601String() : null, $days)], $shown),
            'more' => count($all) - count($shown),
        ];
    }

    /** @return list<ProvidesRegion> */
    private function providers(): array
    {
        $all = [];

        foreach ($this->modules->all() as $module) {
            $class = $module->region();
            $class === null || $all[] = $this->container->make($class);
        }

        // Joined, then the CRM, then the first home, then the first lead.
        $order = ['Joined', 'CRM sends homes', 'First home live', 'First lead'];
        usort($all, fn (ProvidesRegion $a, ProvidesRegion $b): int => array_search($a->heading(), $order, true) <=> array_search($b->heading(), $order, true));

        return $all;
    }
}
