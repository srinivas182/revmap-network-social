<?php

declare(strict_types=1);

namespace App\Modules\Control;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Work\WorkItem;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Everything that waits for SRE, from every module, with one owner for each. */
final class WorkList
{
    public function __construct(private readonly ModuleRegistry $modules, private readonly Container $container, private readonly Notifier $notifier, private readonly Features $features) {}

    /** @return array<string, WorkItem> */
    public function items(): array
    {
        $items = [];

        foreach ($this->modules->all() as $module) {
            foreach ($module->work() === null || ! $module->isCore() && $this->features->audience($module->switchKey()) === Audience::Off ? [] : $this->container->make($module->work())->waiting() as $item) {
                $items[$item->key] = $item;
            }
        }

        return $items;
    }

    /**
     * Gives new things an owner, and closes what is decided.
     *
     * @return array<string, WorkItem>
     */
    public function refresh(): array
    {
        $items = $this->items();

        DB::transaction(function () use ($items): void {
            // Two servers may do this at the same moment.
            DB::select('select pg_advisory_xact_lock(12001)');
            $rows = DB::table('work_items')->whereNull('done_at')->orWhereIn('key', array_keys($items))->get()->keyBy('key');
            DB::table('work_items')->whereNull('done_at')->whereNotIn('key', array_keys($items))->update(['done_at' => now()]);
            $staff = self::staff();
            $load = $rows->whereNull('done_at')->whereIn('key', array_keys($items))->countBy('owner_id')->all();

            foreach ($items as $key => $item) {
                $row = $rows->get($key);
                $isOpen = $row !== null && $row->done_at === null;
                $mayKeep = $isOpen && $row->owner_id !== $item->not && isset($staff[$row->owner_id]) && self::fits($staff[$row->owner_id], $item);

                if ($mayKeep) {
                    continue;
                }

                $owner = self::pick($staff, $item, $load);
                $load[$owner ?? 0] = ($load[$owner ?? 0] ?? 0) + 1;
                $since = $isOpen ? $row->since : $item->since;
                DB::table('work_items')->upsert([['key' => $key, 'area' => $item->area->value, 'kind' => $item->kind, 'owner_id' => $owner, 'since' => $since, 'due_at' => CarbonImmutable::parse($since)->addHours($item->hours), 'told' => $isOpen ? $row->told : 0, 'done_at' => null]], ['key']);
            }
        });

        return $items;
    }

    /** The owner hears it when time is up. When the same time passes again, everyone who runs SRE hears it. */
    public function remind(): void
    {
        $items = $this->refresh();
        $staff = self::staff();

        foreach (DB::table('work_items')->whereNull('done_at')->where('due_at', '<', now())->where('told', '<', 2)->get() as $row) {
            $item = $items[$row->key] ?? null;
            $due = CarbonImmutable::parse($row->due_at);
            $isAgain = $item !== null && $due->addHours($item->hours)->isPast();

            if ($item === null || ($row->told === 1 && ! $isAgain)) {
                continue;
            }

            $people = $isAgain ? $staff->whereNull('staff_areas') : $staff->where('id', $row->owner_id);

            foreach ($people as $person) {
                $this->notifier->tell($person, new Alert(AlertKind::Work, "work.{$row->key}.{$due->timestamp}.".($isAgain ? 2 : 1), "Too late: {$item->title}", "{$item->kind}. It waits since {$item->since->setTimezone('Australia/Melbourne')->format('j F, g:i a')}.", $item->href, text: "SRE: {$item->title} waits too long. ".url($item->href)));
            }

            DB::table('work_items')->where('key', $row->key)->update(['told' => $isAgain ? 2 : 1]);
        }
    }

    /** @return Collection<int, User> */
    public static function staff(): Collection
    {
        return User::query()->where('is_staff', true)->whereNull('suspended_at')->orderBy('id')->get()->keyBy('id');
    }

    public static function fits(User $person, WorkItem $item): bool
    {
        return $person->id !== $item->not && ($person->staff_areas === null || in_array($item->area->value, $person->staff_areas, true));
    }

    /**
     * Someone who has this as their job comes before someone who may do everything; then whoever has least to do.
     *
     * @param  Collection<int, User>  $staff
     * @param  array<int|string, int>  $load
     */
    private static function pick(Collection $staff, WorkItem $item, array $load): ?int
    {
        return $staff->filter(fn (User $one): bool => self::fits($one, $item))->sortBy(fn (User $one): array => [$one->staff_areas === null ? 1 : 0, $load[$one->id] ?? 0, $one->id])->first()?->id;
    }
}
