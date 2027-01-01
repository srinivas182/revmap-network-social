<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\Sharing\Contracts\Brought;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Support\Cents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** What a rule would have paid. It changes nothing. */
final class TryOut
{
    public function __construct(private readonly Engine $engine, private readonly Receipts $receipts, private readonly ShareTrail $trail, private readonly AgencyDirectory $directory, private readonly OpenTimes $homes) {}

    /** @return array{payments: int, money: int, people: int, sre: int, unsold: int, rows: list<array{at: string, about: string, number: string, money: int, parts: list<array{who: string, name: string|null, cents: int}>}>} */
    public function run(RewardRule $rule, int $days): array
    {
        $terms = $rule->read();
        $rows = [];
        $sum = ['money' => 0, 'people' => 0, 'sre' => 0, 'unsold' => 0];
        $payments = 0;

        foreach (array_merge(...array_map(fn (string $kind): array => $this->receipts->between(CarbonImmutable::now()->subDays($days), CarbonImmutable::now(), $kind), $rule->kinds())) as $receipt) {
            $chain = $this->engine->chain($receipt);
            $first = $terms->months === null ? null : $this->receipts->firstPaid($receipt->payerId, $receipt->kind);
            $over = $first !== null && $receipt->at->gte($first->addMonthsNoOverflow((int) $terms->months));

            foreach ($receipt->lines as $line) {
                $base = $this->engine->base($rule, $line['net'], $line['social']);
                // Refunds are taken off, as they would be.
                $left = fn (int $of): int => $of - ($receipt->total === 0 ? 0 : intdiv($of * $receipt->back + intdiv($receipt->total, 2), $receipt->total));
                $full = $left($this->engine->base($rule, $this->engine->counted($line['net'], $line['gross']), $line['social']));
                $base = $left($base);

                if ($base < 1 || ! $terms->fits($line['subject'] === null || $receipt->kind !== 'listing' ? null : $this->homes->home($line['subject'])?->fullAddress)) {
                    continue;
                }

                $payments++;
                $parts = [];
                $home = $line['subject'] === null ? null : DB::table('reward_homes')->where('listing_id', $line['subject'])->first();
                $due = $terms->release === 'paid' || ($home !== null && ($terms->release === 'ended' || $home->is_sold || ($terms->release === 'closed' && $home->is_closed)));

                foreach ($terms->parts($base, $full) as $key => $cents) {
                    $who = Who::from($key);

                    if (! $due && $who !== Who::Sre) {
                        $parts[] = ['who' => $key, 'name' => null, 'cents' => $cents];
                        $sum['unsold'] += $cents;
                    } elseif ($who === Who::Sharer) {
                        $team = $terms->agency || $receipt->agencyId === null ? [] : array_keys($this->directory->everyone($receipt->agencyId));
                        $found = Credit::divide($terms, $this->trail->forHome((int) $line['subject']), $team);
                        $names = User::query()->whereKey(array_keys($found))->pluck('name', 'id');

                        foreach (Cents::divide($cents, array_map(fn (array $one): int => $one['weight'], $found)) as $user => $part) {
                            $parts[] = ['who' => $key, 'name' => $names[$user] ?? 'A closed account', 'cents' => $part];
                        }

                        $sum[$found === [] ? 'sre' : 'people'] += $cents;
                        $found === [] && $parts[] = ['who' => $key, 'name' => null, 'cents' => $cents];
                    } else {
                        $person = $over ? null : ($chain[$who->level()] ?? null);
                        $sum[$person === null ? 'sre' : 'people'] += $cents;
                        $parts[] = ['who' => $key, 'name' => $person?->name, 'cents' => $cents];
                    }
                }

                $sum['money'] += $base;
                $rows[] = ['at' => $receipt->at->toIso8601String(), 'about' => $line['product'].', '.$receipt->payer, 'number' => $receipt->number, 'money' => $base, 'parts' => $parts];
            }
        }

        return ['payments' => $payments, ...$sum, 'rows' => array_slice(array_reverse($rows), 0, 40)];
    }

    /**
     * One payment, followed to the end, with invented people.
     *
     * @param  int  $paid  what the customer pays, with GST, in cents
     * @return array{net: int, base: int, lines: list<array{who: string, label: string, percent: string, cents: int}>, sharers: list<array{name: string, cents: int, why: list<string>}>, words: list<string>, months: int|null, year: int}
     */
    public function example(RewardRule $rule, int $paid, bool $gst): array
    {
        $terms = $rule->read();
        $net = $paid - ($gst ? intdiv($paid * 2 + 11, 22) : 0);
        $base = $this->engine->base($rule, $net, null);
        $full = $this->engine->base($rule, $this->engine->counted($net, $paid), null);
        $cents = $terms->parts($base, $full);
        $lines = array_map(fn (string $who): array => ['who' => $who, 'label' => Who::from($who)->label(), 'percent' => $who === 'sre' && $full > $base ? 'the rest, after GST' : Terms::percent($terms->shares[$who]), 'cents' => $cents[$who]], array_keys($cents));
        $found = $terms->has(Who::Sharer) ? Credit::divide($terms, self::story()) : [];
        $sharers = [];

        foreach (Cents::divide($cents['sharer'] ?? 0, array_map(fn (array $one): int => $one['weight'], $found)) as $user => $part) {
            $sharers[] = ['name' => ['Ana', 'Ben', 'Cara'][$user - 1], 'cents' => $part, 'why' => $found[$user]['why']];
        }

        return ['net' => $net, 'base' => $full, 'lines' => $lines, 'sharers' => $sharers, 'words' => $terms->words($rule->kind, $rule->part), 'months' => $terms->months, 'year' => $net - $base + ($cents['sre'] ?? 0)];
    }

    /**
     * Ana and Ben both shared with the buyer. Cara brought a visitor who did not buy.
     *
     * @return list<Brought>
     */
    private static function story(): array
    {
        $day = CarbonImmutable::now('Australia/Melbourne')->startOfDay()->setTime(10, 0);
        $share = fn (int $user, int $ago): array => ['user' => $user, 'title' => '12 Sample Street', 'at' => $day->subDays($ago), 'own' => false];

        return [new Brought('lead:1', null, 'bought', [$share(1, 20), $share(2, 12)], $day), new Brought('lead:2', null, 'came', [$share(3, 9)], $day)];
    }
}
