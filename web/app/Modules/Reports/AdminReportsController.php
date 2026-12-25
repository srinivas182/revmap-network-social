<?php

declare(strict_types=1);

namespace App\Modules\Reports;

use App\Models\User;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Reports\Check;
use App\Platform\Reports\Figure;
use App\Platform\Reports\ProvidesFigures;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\StaffArea;
use App\Platform\Support\Sheet;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** One page with every number SRE runs on, by month. Each module counts its own, so a number here is the number there. */
final class AdminReportsController
{
    public function __construct(private readonly CurrentRole $current, private readonly ModuleRegistry $modules, private readonly Container $container) {}

    public function index(Request $request): Response
    {
        $months = $this->months($request);
        // The proof reads the whole ledger, so it is kept for a while.
        $checks = Cache::remember('reports.checks', now()->addMinutes(30), fn (): array => ['at' => now()->toIso8601String(), 'rows' => collect($this->sources())->flatMap(fn (ProvidesFigures $one): array => $one->checks())->map(fn (Check $one): array => (array) $one)->all()]);

        return Inertia::render('reports/admin', [
            'months' => $months, 'count' => count($months), 'figures' => $this->figures($months),
            'checks' => ['at' => $checks['at'], 'rows' => array_values(array_filter($checks['rows'], fn (array $one): bool => $one['href'] === null || $this->may($one['href'])))],
        ]);
    }

    public function again(): RedirectResponse
    {
        Cache::forget('reports.checks');

        return back()->with('message', 'Checked again.');
    }

    public function table(Request $request): StreamedResponse
    {
        $months = $this->months($request);

        return Sheet::download('sre-report-'.end($months).'.csv', ['Part', 'What', 'From', ...$months, 'Together'], array_map(fn (array $one): array => [$one['group'], $one['label'].($one['unit'] === 'cents' ? ', $' : ''), $one['from'], ...array_map(fn (int $value): int|float => $one['unit'] === 'cents' ? $value / 100 : $value, $one['values']), $one['unit'] === 'cents' ? $one['total'] / 100 : $one['total']], $this->figures($months)));
    }

    public function pdf(#[CurrentUser] User $user, Request $request, Printer $printer): HttpResponse
    {
        $months = $this->months($request);
        $show = fn (array $one, int $value): string => $one['unit'] === 'cents' ? '$'.number_format($value / 100) : number_format($value);
        $figures = $this->figures($months);
        $label = fn (string $month): string => CarbonImmutable::parse("{$month}-01")->format('M Y');
        $last = array_slice(array_keys($months), -6);
        $parts = collect($figures)->groupBy('group')->map(fn (Collection $some, string $group): array => ['type' => 'table', 'title' => $group, 'head' => ['', ...array_map(fn (int $at): string => $label($months[$at]), $last), 'Together'], 'rows' => array_values($some->map(fn (array $one): array => [$one['label'], ...array_map(fn (int $at): string => $show($one, $one['values'][$at]), $last), $show($one, $one['total'])])->all())])->values()->all();

        return $printer->pdf(['title' => 'Social Real Estate in numbers', 'under' => $label($months[0]).' to '.$label(end($months)), 'day' => now('Australia/Melbourne')->toDateString(), 'by' => ['name' => $user->name, 'agency' => 'SRE Admin', 'phone' => null], 'numbers' => array_values(array_map(fn (array $one): array => ['label' => $one['label'], 'value' => $show($one, $one['total']), 'note' => $one['from']], array_filter($figures, fn (array $one): bool => $one['isTotal']))), 'parts' => $parts, 'notes' => ['Income is without GST and after refunds. Rewards come from the ledger.']], 'sre-numbers-'.end($months));
    }

    /** @return non-empty-list<string> */
    private function months(Request $request): array
    {
        $count = in_array($request->integer('months'), [3, 6, 12, 24], true) ? $request->integer('months') : 12;

        return array_map(fn (int $ago): string => CarbonImmutable::now('Australia/Melbourne')->startOfMonth()->subMonths($ago)->format('Y-m'), range($count - 1, 0));
    }

    /**
     * @param  non-empty-list<string>  $months
     * @return list<array{group: string, label: string, unit: string, from: string, href: string|null, isTotal: bool, sum: string, values: list<int>, total: int}>
     */
    private function figures(array $months): array
    {
        $all = collect($this->sources())->flatMap(fn (ProvidesFigures $one): array => $one->figures($months))->filter(fn (Figure $one): bool => $one->href === null || $this->may($one->href));
        $order = ['Income', 'Rewards', 'Growth', 'CRM links', 'Help desk'];

        return array_values($all->sortBy(fn (Figure $one): int => (int) array_search($one->group, $order, true))->map(function (Figure $one): array {
            $values = array_values($one->months);
            $some = array_filter($values);
            $total = match ($one->sum) {
                'last' => (int) end($values), 'middle' => $some === [] ? 0 : (int) round(array_sum($some) / count($some)), default => array_sum($values)
            };

            return ['group' => $one->group, 'label' => $one->label, 'unit' => $one->unit, 'from' => $one->from, 'href' => $one->href, 'isTotal' => $one->isTotal, 'sum' => $one->sum, 'values' => $values, 'total' => $total];
        })->all());
    }

    /** @return list<ProvidesFigures> */
    private function sources(): array
    {
        $found = [];

        foreach ($this->modules->all() as $module) {
            if ($module->figures() !== null) {
                $found[] = $this->container->make($module->figures());
            }
        }

        return $found;
    }

    /** Someone who may not open the page behind a number does not read the number here either. */
    private function may(string $path): bool
    {
        foreach (Route::getRoutes()->match(Request::create($path))->gatherMiddleware() as $rule) {
            if (is_string($rule) && str_starts_with($rule, 'staff:')) {
                return $this->current->get()?->can(StaffArea::from(substr($rule, 6))) === true;
            }
        }

        return true;
    }
}
