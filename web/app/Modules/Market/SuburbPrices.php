<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Modules\Market\Contracts\SuburbFacts;
use App\Platform\Features\Features;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;
use stdClass;

/** Prices and rents of one suburb over time, each with who published it and until when. */
final readonly class SuburbPrices implements SuburbFacts
{
    private const LABELS = ['house' => 'Houses', 'unit' => 'Units', 'land' => 'Land', 'rent-house' => 'Houses', 'rent-unit' => 'Units'];

    public function __construct(private Features $features) {}

    public function of(string $slug): ?array
    {
        if (! $this->features->enabled('market.prices', auth()->user())) {
            return null;
        }

        $rows = DB::table('market_middles')->where('suburb', $slug)->orderBy('ends_on')->get();
        $files = Load::query()->whereKey($rows->pluck('file_id')->unique())->get()->keyBy('id');
        $sales = Sale::query()->where('suburb', $slug)->whereNull('hidden_at')->where('sold_on', '>', today()->subYear())->selectRaw('kind, file_id, count(*) as total, percentile_cont(0.5) within group (order by price) as middle, max(sold_on) as until')->groupBy('kind', 'file_id')->toBase()->get();
        $lines = [];

        foreach ($rows->groupBy(fn (stdClass $one): string => "{$one->kind}|{$one->span}") as $key => $points) {
            [$kind, $span] = explode('|', $key);
            $last = $points->last() ?? throw new LogicException('A group is never empty.');
            $file = $files->get($last->file_id);
            // A year ago is the same quarter of last year, or the year before.
            $before = $points->first(fn (stdClass $one): bool => CarbonImmutable::parse($one->ends_on)->isSameDay(CarbonImmutable::parse($last->ends_on)->subYear()));

            if ($file !== null) {
                $lines[] = ['kind' => $kind, 'label' => self::LABELS[$kind] ?? $kind, 'isRent' => str_starts_with($kind, 'rent'), 'span' => $span, 'now' => (int) $last->price, 'until' => (string) $last->ends_on, 'change' => $before === null || (int) $before->price === 0 ? null : round(($last->price - $before->price) * 100 / $before->price, 1), 'points' => array_values($points->map(fn (stdClass $one): array => ['at' => (string) $one->ends_on, 'price' => (int) $one->price])->all()), 'credit' => $file->credit()];
            }
        }

        // The longest line of each kind is the one worth drawing.
        usort($lines, fn (array $a, array $b): int => count($b['points']) <=> count($a['points']));
        $order = array_keys(self::LABELS);
        $lines = array_values(collect($lines)->unique('kind')->sortBy(fn (array $one): int => (int) array_search($one['kind'], $order, true))->all());
        $sold = [];

        foreach ($sales as $one) {
            $file = $one->file_id === null ? null : Load::query()->whereKey($one->file_id)->first();
            $sold[] = ['label' => self::LABELS[$one->kind], 'total' => (int) $one->total, 'middle' => $one->total >= 5 ? (int) round((float) $one->middle) : null, 'credit' => $file?->credit() ?? ['name' => 'Social Real Estate', 'link' => null, 'licence' => null, 'until' => (string) $one->until, 'loaded' => today()->toDateString()]];
        }

        return $lines === [] && $sold === [] ? null : ['lines' => $lines, 'sold' => $sold];
    }
}
