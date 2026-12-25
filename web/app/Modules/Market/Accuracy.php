<?php

declare(strict_types=1);

namespace App\Modules\Market;

use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;

/** We try our range on homes that sold, with only the sales that were known the day before. The result is on the site for everyone. */
final readonly class Accuracy
{
    /** Fewer homes say nothing about a state. */
    public const ENOUGH = 50;

    private const MOST = 1500;

    public function __construct(private Range $range, private Settings $settings) {}

    public function test(): int
    {
        $total = 0;

        foreach (Sale::query()->distinct()->pluck('state') as $state) {
            $tried = $given = $inside = $close = 0;
            $off = [];
            // Always the same mix of homes, so one month can be compared with the next.
            $sales = Sale::query()->where('state', $state)->whereNull('hidden_at')->where('sold_on', '>', today()->subYear())->orderByRaw("md5(id::text || 'sre')")->limit(self::MOST)->get();

            foreach ($sales as $one) {
                $tried++;
                $answer = $this->range->of(['kind' => $one->kind, 'suburb' => $one->suburb, 'beds' => $one->beds, 'baths' => $one->baths, 'cars' => $one->cars, 'land' => $one->land], on: $one->sold_on, not: $one->id);

                if (is_string($answer)) {
                    continue;
                }

                $given++;
                $inside += (int) ($one->price >= $answer['low'] && $one->price <= $answer['high']);
                $off[] = $far = abs($one->price - $answer['middle']) * 100 / $one->price;
                $close += (int) ($far <= 15);
            }

            if ($tried === 0) {
                continue;
            }

            sort($off);
            DB::table('market_tests')->updateOrInsert(['day' => today()->toDateString(), 'state' => $state], ['tried' => $tried, 'given' => $given, 'inside' => $inside, 'close' => $close, 'off' => $off === [] ? 0 : min(999, round($off[intdiv(count($off), 2)], 1))]);
            $total += $tried;
        }

        return $total;
    }

    /** @return array<string, array{state: string, day: string, tried: int, given: int, inside: int, close: int, off: float, open: bool}> the last test of each state; inside and close are of 100 */
    public function now(): array
    {
        $least = (int) $this->settings->get('market.least-close');
        $found = [];

        foreach (DB::table('market_tests')->whereIn('id', DB::table('market_tests')->selectRaw('max(id)')->groupBy('state'))->orderBy('state')->get() as $one) {
            $of = fn (int $part): int => $one->given === 0 ? 0 : (int) round($part * 100 / $one->given);
            $found[(string) $one->state] = ['state' => (string) $one->state, 'day' => (string) $one->day, 'tried' => (int) $one->tried, 'given' => (int) $one->given, 'inside' => $of($one->inside), 'close' => $of($one->close), 'off' => (float) $one->off, 'open' => $one->given >= self::ENOUGH && $of($one->close) >= $least];
        }

        return $found;
    }

    /** Why we give no range in this state, or null when we do. */
    public function problem(string $state): ?string
    {
        $test = $this->now()[$state] ?? null;

        return match (true) {
            $test === null || $test['given'] < self::ENOUGH => "We do not have enough sales in {$state} yet, so we give no range there.",
            ! $test['open'] => "Our ranges in {$state} are not close enough yet, so we do not show them.",
            default => null,
        };
    }
}
