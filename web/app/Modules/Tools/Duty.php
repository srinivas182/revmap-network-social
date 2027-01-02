<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use Illuminate\Support\Facades\DB;

/** Stamp duty from the tables of the states. An estimate, never advice: every answer names its source and its day. */
final class Duty
{
    public const NAMES = ['VIC' => 'Victoria', 'NSW' => 'New South Wales', 'QLD' => 'Queensland', 'WA' => 'Western Australia', 'SA' => 'South Australia', 'TAS' => 'Tasmania', 'ACT' => 'Australian Capital Territory', 'NT' => 'Northern Territory'];

    /**
     * Read on the pages of the states on 26 December 2026. Rows: over, sum, for each $100, counts the whole price.
     *
     * @var list<array{string, string, string, list<array{over: int, base: float, per: float, whole?: bool}>}>
     */
    public const STARTING = [
        ['VIC', 'all', 'https://www.sro.vic.gov.au/non-principal-place-residence-dutiable-property-current-rates', [['over' => 0, 'base' => 0, 'per' => 1.4], ['over' => 25_000, 'base' => 350, 'per' => 2.4], ['over' => 130_000, 'base' => 2_870, 'per' => 6], ['over' => 960_000, 'base' => 0, 'per' => 5.5, 'whole' => true], ['over' => 2_000_000, 'base' => 110_000, 'per' => 6.5]]],
        ['VIC', 'live', 'https://www.sro.vic.gov.au/rates-taxes-duties-and-levies/principal-place-residence-current-rates', [['over' => 0, 'base' => 0, 'per' => 1.4], ['over' => 25_000, 'base' => 350, 'per' => 2.4], ['over' => 130_000, 'base' => 2_870, 'per' => 5], ['over' => 440_000, 'base' => 18_370, 'per' => 6]]],
        ['NSW', 'all', 'https://www.revenue.nsw.gov.au/taxes-duties-levies-royalties/transfer-duty/understanding-transfer-duty/calculate-transfer-duty', [['over' => 0, 'base' => 0, 'per' => 1.25], ['over' => 18_000, 'base' => 225, 'per' => 1.5], ['over' => 38_000, 'base' => 525, 'per' => 1.75], ['over' => 103_000, 'base' => 1_662, 'per' => 3.5], ['over' => 387_000, 'base' => 11_602, 'per' => 4.5], ['over' => 1_290_000, 'base' => 52_237, 'per' => 5.5], ['over' => 3_870_000, 'base' => 194_137, 'per' => 7]]],
        ['QLD', 'all', 'https://qro.qld.gov.au/duties/transfer-duty/how-much-you-pay/rates', [['over' => 5_000, 'base' => 0, 'per' => 1.5], ['over' => 75_000, 'base' => 1_050, 'per' => 3.5], ['over' => 540_000, 'base' => 17_325, 'per' => 4.5], ['over' => 1_000_000, 'base' => 38_025, 'per' => 5.75]]],
        ['QLD', 'live', 'https://qro.qld.gov.au/duties/transfer-duty/calculate/concession-rates/', [['over' => 0, 'base' => 0, 'per' => 1], ['over' => 350_000, 'base' => 3_500, 'per' => 3.5], ['over' => 540_000, 'base' => 10_150, 'per' => 4.5], ['over' => 1_000_000, 'base' => 30_850, 'per' => 5.75]]],
        ['WA', 'all', 'https://www.wa.gov.au/organisation/department-of-treasury-and-finance/transfer-duty-assessment', [['over' => 0, 'base' => 0, 'per' => 1.9], ['over' => 120_000, 'base' => 2_280, 'per' => 2.85], ['over' => 150_000, 'base' => 3_135, 'per' => 3.8], ['over' => 360_000, 'base' => 11_115, 'per' => 4.75], ['over' => 725_000, 'base' => 28_453, 'per' => 5.15]]],
        ['SA', 'all', 'https://www.revenuesa.sa.gov.au/stampduty/rate-of-stamp-duty', [['over' => 0, 'base' => 0, 'per' => 1], ['over' => 12_000, 'base' => 120, 'per' => 2], ['over' => 30_000, 'base' => 480, 'per' => 3], ['over' => 50_000, 'base' => 1_080, 'per' => 3.5], ['over' => 100_000, 'base' => 2_830, 'per' => 4], ['over' => 200_000, 'base' => 6_830, 'per' => 4.25], ['over' => 250_000, 'base' => 8_955, 'per' => 4.75], ['over' => 300_000, 'base' => 11_330, 'per' => 5], ['over' => 500_000, 'base' => 21_330, 'per' => 5.5]]],
        ['TAS', 'all', 'https://www.sro.tas.gov.au/property-transfer-duties/rates-of-duty', [['over' => 0, 'base' => 50, 'per' => 0], ['over' => 3_000, 'base' => 50, 'per' => 1.75], ['over' => 25_000, 'base' => 435, 'per' => 2.25], ['over' => 75_000, 'base' => 1_560, 'per' => 3.5], ['over' => 200_000, 'base' => 5_935, 'per' => 4], ['over' => 375_000, 'base' => 12_935, 'per' => 4.25], ['over' => 725_000, 'base' => 27_810, 'per' => 4.5]]],
        ['ACT', 'all', 'https://www.revenue.act.gov.au/duties/conveyance-duty/non-commercial-transfer-duty', [['over' => 0, 'base' => 0, 'per' => 1.2], ['over' => 200_000, 'base' => 2_400, 'per' => 2.2], ['over' => 300_000, 'base' => 4_600, 'per' => 3.4], ['over' => 500_000, 'base' => 11_400, 'per' => 4.32], ['over' => 750_000, 'base' => 22_200, 'per' => 5.9], ['over' => 1_000_000, 'base' => 36_950, 'per' => 6.4], ['over' => 1_455_000, 'base' => 0, 'per' => 4.54, 'whole' => true]]],
        ['ACT', 'live', 'https://www.revenue.act.gov.au/duties/conveyance-duty/non-commercial-transfer-duty', [['over' => 0, 'base' => 0, 'per' => 0.28], ['over' => 260_000, 'base' => 728, 'per' => 2.2], ['over' => 300_000, 'base' => 1_608, 'per' => 3.4], ['over' => 500_000, 'base' => 8_408, 'per' => 4.32], ['over' => 750_000, 'base' => 19_208, 'per' => 5.9], ['over' => 1_000_000, 'base' => 33_958, 'per' => 6.4], ['over' => 1_455_000, 'base' => 0, 'per' => 4.54, 'whole' => true]]],
        // The Territory uses a formula up to $525,000. It is in formula() below.
        ['NT', 'all', 'https://treasury.nt.gov.au/dtf/territory-revenue-office/stamp-duty', [['over' => 525_000, 'base' => 0, 'per' => 4.95, 'whole' => true], ['over' => 3_000_000, 'base' => 0, 'per' => 5.75, 'whole' => true], ['over' => 5_000_000, 'base' => 0, 'per' => 5.95, 'whole' => true]]],
    ];

    /** Victoria lowers the rate for a home to live in only up to this price. */
    private const VIC_LIVE = 550_000;

    /**
     * @param  string  $who  live for a home to live in, first for a first home, or let for an investment
     * @return array{sum: int, isMost: bool, notes: list<string>, source: string, checked: string} whole dollars
     */
    public function of(string $state, int $price, string $who, bool $isNew = false): array
    {
        $rows = DB::table('duty_rates')->where('state', $state)->get()->keyBy('kind');
        $all = $rows['all'] ?? abort(404);
        $isLive = $who !== 'let' && isset($rows['live']) && ($state !== 'VIC' || $price <= self::VIC_LIVE);
        $row = $isLive ? $rows['live'] : $all;
        $sum = $this->sum($state, $price, json_decode((string) $row->bands, true, flags: JSON_THROW_ON_ERROR));
        [$sum, $isMost, $notes] = $who === 'first' ? $this->first($state, $price, $sum, $isNew) : [$sum, false, $this->words($state, $price, $who, $isLive, isset($rows['live']))];

        return ['sum' => (int) round($sum), 'isMost' => $isMost, 'notes' => $notes, 'source' => (string) $row->source, 'checked' => (string) $row->checked_on];
    }

    /**
     * Why it is the same, or not, for someone who lives there and someone who rents it out. Without it a button seems to do nothing.
     *
     * @return list<string>
     */
    private function words(string $state, int $price, string $who, bool $isLive, bool $hasLive): array
    {
        $lower = $hasLive && ($state !== 'VIC' || $price <= self::VIC_LIVE);

        return match (true) {
            $isLive => ['With the lower rate for a home that you live in.'],
            $who === 'let' && $lower => ['The lower rate is only for a home that you live in.'],
            default => [self::NAMES[$state].' takes the same duty at this price if you live in it or rent it out.'],
        };
    }

    /** @param list<array{over: int|float, base: int|float, per: int|float, whole?: bool}> $bands */
    private function sum(string $state, int $price, array $bands): float
    {
        if ($state === 'NT' && $price < 525_000) {
            return 0.06571441 * ($price / 1000) ** 2 + 15 * ($price / 1000);
        }

        $sum = 0.0;

        foreach ($bands as $band) {
            if ($price > $band['over'] || $price === (int) $band['over'] && ($band['whole'] ?? false) && $state === 'NT') {
                // Each part of a hundred counts as a full hundred.
                $sum = $band['base'] + ceil(($price - (($band['whole'] ?? false) ? 0 : $band['over'])) / 100) * $band['per'];
            }
        }

        return $sum;
    }

    /** @return array{float, bool, list<string>} */
    private function first(string $state, int $price, float $usual, bool $isNew): array
    {
        return match ($state) {
            'VIC' => match (true) {
                $price <= 600_000 => [0.0, false, ['No duty on a first home up to $600,000.']],
                $price <= 750_000 => [$usual * ($price - 600_000) / 150_000, false, ['A first home from $600,001 to $750,000 pays a part.']],
                default => [$usual, false, ['A first home over $750,000 pays the usual duty.']],
            },
            'NSW' => match (true) {
                $price <= 800_000 => [0.0, false, ['No duty on a first home up to $800,000.']],
                $price < 1_000_000 => [$usual, true, ['A first home from $800,001 to under $1,000,000 pays less than this. Revenue NSW tells you the sum.']],
                default => [$usual, false, ['A first home from $1,000,000 pays the usual duty.']],
            },
            'QLD' => match (true) {
                $isNew => [0.0, false, ['No duty on a new first home.']],
                $price < 800_000 => [max(0.0, $usual - ($price < 710_000 ? 17_350 : 17_350 - 1_735 * (intdiv($price - 710_000, 10_000) + 1))), false, ['With the first home concession, for homes under $800,000.']],
                default => [$usual, false, ['A first home from $800,000 pays the rate for a home that you live in.']],
            },
            'WA' => match (true) {
                $price <= 600_000 => [0.0, false, ['No duty on a first home up to $600,000.']],
                $price <= 800_000 => [ceil(($price - 600_000) / 100) * 16.15, false, ['With the first home owner rate, up to $800,000.']],
                default => [$usual, false, ['A first home over $800,000 pays the usual duty.']],
            },
            'SA' => $isNew ? [0.0, false, ['No duty on a new first home.']] : [$usual, false, ['South Australia helps with a new first home only.']],
            'ACT' => [0.0, false, ['No duty if none of the buyers, or their partners, owned a home in the last five years.']],
            default => [$usual, false, [self::NAMES[$state].' has no lower duty for a first home now. Ask about grants.']],
        };
    }
}
