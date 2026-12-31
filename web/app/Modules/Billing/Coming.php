<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Modules\Listings\Contracts\HomesToPublish;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** What waits for the next monthly bill. Such a home has no invoice of its own, so people look for one. Here they find it. */
final readonly class Coming
{
    private const MOST = 100;

    public function __construct(private HomesToPublish $homes) {}

    /**
     * @param  list<int>  $payers  these see all of theirs
     * @param  int|null  $agency  and this agency pays for the homes of this agent
     * @return list<array{id: int, home: string|null, why: string, amount: int, on: string, payer: string}>
     */
    public function of(array $payers, ?int $agency, int $agentId): array
    {
        return $this->rows(fn (Builder $plan): Builder => $plan->where(fn (Builder $any) => $any->whereIn('payer_id', $payers)
            ->when($agency !== null, fn (Builder $query) => $query->orWhere(fn (Builder $own) => $own->whereIn('payer_id', Payer::query()->where('agency_id', $agency)->select('id'))->whereIn('listing_id', DB::table('listings')->where('agent_id', $agentId)->select('id'))))));
    }

    /** @return list<array{id: int, home: string|null, why: string, amount: int, on: string, payer: string}> for HQ, by payer or by a part of the name of the home */
    public function all(string $search = ''): array
    {
        $like = '%'.addcslashes($search, '%_\\').'%';

        return $this->rows(fn (Builder $plan): Builder => $plan->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereLike('words', $like)->orWhereHas('payer', fn (Builder $payer) => $payer->whereLike('name', $like)->orWhereLike('email', $like)))));
    }

    /**
     * @param  Closure(Builder<FeePlan>): Builder<FeePlan>  $which
     * @return list<array{id: int, home: string|null, why: string, amount: int, on: string, payer: string}>
     */
    private function rows(Closure $which): array
    {
        $parts = FeePart::query()->with('plan.payer')->where('status', 'waiting')->whereHas('plan', fn (Builder $plan) => $which($plan->whereHas('payer', fn (Builder $payer) => $payer->whereNotNull('monthly_limit'))))->orderBy('due_on')->orderBy('id')->limit(self::MOST)->get();
        $addresses = $this->homes->addresses(array_values($parts->pluck('plan.listing_id')->unique()->all()));

        return array_values($parts->map(fn (FeePart $one): array => ['id' => $one->id, 'home' => $addresses[$one->plan->listing_id] ?? null, 'why' => $one->words(), 'amount' => $one->amount, 'on' => self::day($one)->toDateString(), 'payer' => $one->plan->payer->name])->sortBy('on')->values()->all());
    }

    /** The bill on which it stands. The bill of this month is written already, so what comes now waits for the next one. */
    public static function day(FeePart $one): CarbonImmutable
    {
        $first = Product::today()->startOfMonth();
        $payer = $one->plan->payer;

        if ($payer->monthly_limit === null) {
            return $one->due_on;
        }

        $next = $payer->monthly_on?->gte($first) ? $first->addMonthNoOverflow() : $first;
        // Due in the middle of a month: it stands on the bill of the month after.
        $due = $one->due_on->day === 1 ? $one->due_on : $one->due_on->addMonthNoOverflow()->startOfMonth();

        return $due->max($next);
    }
}
