<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Launch\Gate;
use App\Platform\Launch\ProvidesGates;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/** Everything that must be right before the doors open: what we see ourselves, and what a person says is done. */
final readonly class Board
{
    /** @var array<string, array{0: string, 1: string, 2: string, 3: bool, 4: string|null}> label, words, who, must, where */
    public const TICKS = [
        'prices' => ['Prices and packages agreed', 'Packages, adverts, AI credits, Boost and Early Access. The amounts there now are samples.', 'Wes', true, '/admin/packages'],
        'samples' => ['Samples of the moved data checked', 'Look at ten homes, the agencies and the people beside the old site.', 'Wes', true, '/admin/launch/move'],
        'terms' => ['Terms and privacy approved', 'A lawyer reads both pages.', 'Lawyer', true, '/admin/pages'],
        'plan' => ['Data breach plan read', 'And the words for the people it touches.', 'Lawyer', true, '/admin/security/plan'],
        'books' => ['Invoice and GST approved', 'The accountant looks at one real invoice and the monthly bill.', 'Accountant', true, '/admin/money'],
        'outside' => ['Outside security test passed', 'By a company that did not build this. No critical or high finding is open.', 'Outside company', true, '/admin/security'],
        'old-closed' => ['Old website closed', 'It has open doors to personal details. Turn it off on the day the address moves, and keep one encrypted copy.', 'MCS', true, null],
        'private' => ['Code private, keys new', 'The repository is private, and no key was ever used on the old site.', 'MCS', true, null],
        'address' => ['Address moved to Cloudflare', 'Then deploy/check-closed.sh finds nothing open.', 'MCS', true, null],
        'names' => ['Test people and homes gone', 'The live server starts empty, with only the moved data.', 'MCS', true, null],
        'watch' => ['Someone watches on opening day', 'From 7 am to 9 pm, with the way back ready: deploy/deploy.sh --undo.', 'MCS', true, '/admin/health'],
        'phone' => ['Someone answers the phone', 'On weekdays and Saturday, for the first month.', 'Wes', true, null],
        'stores' => ['App in the stores', 'Needs the Apple, Google and Expo accounts. The website can open without it.', 'Wes', false, null],
        'insurance' => ['Insurance asked about', 'Professional and cyber insurance. Ask a broker.', 'Wes', false, null],
    ];

    public function __construct(private ModuleRegistry $modules, private Container $container, private Settings $settings, private Pilot $pilot, private Features $features) {}

    /** @return list<array{key: string, label: string, words: string, who: string, href: string|null, must: bool, done: bool, counted: bool, at: string|null, by: string|null, note: string|null}> what is open first */
    public function lines(): array
    {
        $lines = array_map(fn (Gate $one): array => ['key' => $one->key, 'label' => $one->label, 'words' => $one->words, 'who' => $one->who, 'href' => $one->href, 'must' => $one->isMust, 'done' => $one->isDone, 'counted' => true, 'at' => null, 'by' => null, 'note' => null], $this->gates());
        $ticks = DB::table('launch_ticks')->leftJoin('users', 'users.id', '=', 'launch_ticks.done_by')->get(['key', 'done_at', 'note', 'users.name'])->keyBy('key');

        foreach (self::TICKS as $key => [$label, $words, $who, $must, $href]) {
            $tick = $ticks->get($key);
            $lines[] = ['key' => $key, 'label' => $label, 'words' => $words, 'who' => $who, 'href' => $href, 'must' => $must, 'done' => $tick !== null, 'counted' => false, 'at' => $tick === null ? null : CarbonImmutable::parse($tick->done_at)->toIso8601String(), 'by' => $tick?->name, 'note' => $tick?->note];
        }

        $lines = array_map(fn (array $one): array => [...$one, 'href' => $this->door($one['href'])], $lines);
        usort($lines, fn (array $a, array $b): int => [$a['done'], ! $a['must']] <=> [$b['done'], ! $b['must']]);

        return $lines;
    }

    /** A page behind a switch that is off is not there yet, so the link goes to the switch. */
    private function door(?string $href): ?string
    {
        foreach (['/admin/security' => 'module.shield', '/admin/ideas' => 'module.ideas'] as $page => $switch) {
            if ($href !== null && str_starts_with($href, $page) && $this->features->audience($switch) === Audience::Off) {
                return '/admin/modules?find='.rawurlencode($this->features->definitions()[$switch]->name);
            }
        }

        return $href;
    }

    public function mustOpen(): int
    {
        return count(array_filter($this->lines(), fn (array $one): bool => $one['must'] && ! $one['done']));
    }

    /** @return list<Gate> */
    private function gates(): array
    {
        $gates = [];

        foreach ($this->modules->all() as $module) {
            $class = $module->launch();
            $source = $class === null ? null : $this->container->make($class);
            $source instanceof ProvidesGates && array_push($gates, ...$source->gates());
        }

        $moved = DB::table('launch_moves')->latest('id')->first();
        $need = (int) $this->settings->get('launch.pilot-agencies');
        $days = (int) $this->settings->get('launch.pilot-days');
        $agreed = $this->pilot->agreed();
        $longest = $this->pilot->longest();
        array_push($gates,
            new Gate('moved', 'Data of the old site moved', $moved !== null && (bool) $moved->is_real && (bool) $moved->ok, $moved === null ? 'Practise twice, then move.' : ($moved->is_real ? 'Moved.' : 'Practised. Not moved yet.'), 'MCS', '/admin/launch/move', order: 22),
            new Gate('pilot-days', "The pilot ran for {$days} days", $longest >= $days, "{$longest} days so far, with real homes and real leads.", 'Wes', '/admin/launch/pilot', order: 60),
            new Gate('pilot-yes', $need === 1 ? 'One pilot agency says: go live' : "{$need} pilot agencies say: go live", $agreed >= $need, "{$agreed} said yes.", 'Wes', '/admin/launch/pilot', order: 61),
        );
        usort($gates, fn (Gate $a, Gate $b): int => $a->order <=> $b->order);

        return $gates;
    }
}
