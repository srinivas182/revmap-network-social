<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\PackageLife;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * How long a package lasts (Wes, 27 December 2026).
 * An owner who paid SRE has 12 months, with any agent, until the home is sold: they paid, and did not get a result yet.
 * A package that an agent paid ends when the agent takes the home off.
 */
final readonly class Again implements PackageLife
{
    private const OPEN = ['running', 'stopped'];

    public function __construct(private HomesToPublish $homes, private HomeOwners $owners, private Settings $settings, private Notifier $notifier, private Audit $audit, private Shelf $shelf, private Fees $fees) {}

    /** Called once, when a package is bought. */
    public function bought(FeePlan $plan, Bill $bill): void
    {
        // Whoever paid for the upgrade, the months of an owner who bought Basic go on.
        $old = isset($plan->rule['up']) ? FeePlan::query()->where('listing_id', $plan->listing_id)->whereKey((int) $plan->rule['up'])->first() : null;
        // What came before for this home is finished, or it would be charged beside the new one.
        FeePlan::query()->where('listing_id', $plan->listing_id)->whereKeyNot($plan->id)->whereIn('status', self::OPEN)->update(['status' => 'over', 'good_until' => null]);

        if ($old?->owner_id !== null) {
            $plan->update($old->only(['owner_id', 'place', 'good_until']));

            return;
        }

        if ($bill->user_id !== null && $bill->payer->agency_id === null && $this->owners->sells($bill->user_id, $plan->listing_id)) {
            $plan->update(['owner_id' => $bill->user_id, 'place' => $this->homes->places([$plan->listing_id])[$plan->listing_id] ?? null, 'good_until' => $plan->started_on->addMonthsNoOverflow($this->months())]);
        }
    }

    /** An agent took the home off. A mistake can be put right for a short time. */
    public function left(int $listingId): void
    {
        foreach ($this->agents($listingId)->whereNull('good_until')->with('payer')->get() as $plan) {
            $until = Product::today()->addDays($this->days());
            $plan->update(['good_until' => $until]);
            // Nobody loses a paid package without hearing it in time.
            $by = $plan->payer->user_id ?? Bill::query()->whereKey(BillLine::query()->whereKey($plan->bill_line_id)->value('bill_id'))->value('user_id');
            $user = User::query()->whereKey($by)->first();
            $address = $this->homes->addresses([$listingId])[$listingId] ?? '';
            $title = 'You took a home off the market';
            $words = "Did you mean to? Bring it back by {$until->format('l j F')}, and nothing changes. After that this package has ended, and a new one is needed.";
            $user === null || $this->notifier->tell($user, new Alert(AlertKind::Work, "package-left.{$plan->id}.{$until->toDateString()}", $title, "{$address}: {$words}", "/listings/{$listingId}", new Letter($title, $title, $user->firstName(), [$address, $words], button: 'Open the home', link: url("/listings/{$listingId}"), key: 'billing.package')));
        }
    }

    public function back(int $listingId): void
    {
        $this->agents($listingId)->update(['good_until' => null]);
    }

    /**
     * Packages that are paid already and fit these homes.
     *
     * @param  list<int>  $listingIds
     * @return array<int, FeePlan> home => package
     */
    public function ready(array $listingIds): array
    {
        $places = array_filter($this->homes->places($listingIds));
        $plans = $places === [] ? collect() : $this->open()->whereIn('place', array_values(array_unique($places)))->orderByDesc('id')->get();
        $found = [];

        foreach ($plans as $plan) {
            foreach (array_keys($places, $plan->place, true) as $home) {
                // Only while the home is off the market everywhere else, and only for the same owner.
                if (! isset($found[$home]) && $plan->owner_id !== null && ! $this->homes->isLive($plan->listing_id) && $this->owners->sells($plan->owner_id, $home)) {
                    $found[$home] = $plan;
                }
            }
        }

        return $found;
    }

    /**
     * Packages that an owner bought before the home was listed.
     *
     * @param  list<int>  $listingIds
     * @return array<int, Prepaid> home => package
     */
    public function prepaid(array $listingIds): array
    {
        $places = array_filter($this->homes->places($listingIds));
        $found = [];

        foreach ($places === [] ? [] : Prepaid::ready()->with(['product', 'line', 'bill'])->whereIn('place', array_values(array_unique($places)))->orderByDesc('id')->get() as $one) {
            foreach (array_keys($places, $one->place, true) as $home) {
                if (! isset($found[$home]) && $this->owners->sells($one->user_id, $home)) {
                    $found[$home] = $one;
                }
            }
        }

        return $found;
    }

    /** The home goes live again on what was paid. */
    public function use(int $listingId, User $by): void
    {
        DB::transaction(function () use ($listingId, $by): void {
            $first = ($this->prepaid([$listingId])[$listingId] ?? null)?->id;
            $bought = $first === null ? null : Prepaid::ready()->with(['line', 'bill'])->whereKey($first)->lockForUpdate()->first();

            if ($bought !== null) {
                $plan = $this->shelf->start($bought, $listingId, (int) $this->homes->value($listingId));
                $this->homes->relist($listingId, (string) $plan->product_id, $by, Rule::from($plan->rule)->campaign === Campaign::PhasedRelease);
                $this->audit->record('package.prepaid-used', "listing:{$listingId}", after: ['bill' => $bought->bill_id, 'until' => $plan->good_until?->toDateString()]);
                $by->id === $plan->owner_id || $this->tell($plan, "prepaid.{$plan->id}", 'Your home is on the site', "{$by->name} listed it with the package you bought.", "Your {$this->months()} months start today. The package is good until {$plan->good_until?->format('j F Y')}, or until the home is sold.");

                return;
            }

            $id = ($this->ready([$listingId])[$listingId] ?? null)?->id;
            $plan = $id === null ? null : $this->open()->whereKey($id)->lockForUpdate()->first();

            if ($plan === null) {
                throw ValidationException::withMessages(['order' => 'There is no paid package for this home any more.']);
            }

            if ($by->id !== $plan->owner_id && $this->rest($plan) > 0) {
                throw ValidationException::withMessages(['order' => 'The owner still pays a part of this package, so the owner says yes first. Press “Ask the seller”.']);
            }

            $old = $plan->listing_id;
            $plan->update(['listing_id' => $listingId]);
            $old === $listingId || $this->homes->letGo($old, false);
            $this->homes->relist($listingId, (string) $plan->product_id, $by);
            $this->audit->record('package.used-again', "listing:{$listingId}", after: ['from' => $old, 'until' => $plan->good_until?->toDateString()]);

            if ($by->id !== $plan->owner_id) {
                $this->tell($plan, "again.{$plan->id}.{$listingId}", 'Your home is for sale again', "{$by->name} used your package. You pay nothing new.", "Your package is good until {$plan->good_until?->format('j F Y')}, or until the home is sold.");
            }
        });
    }

    public function bills(User $owner, int $listingId): array
    {
        return array_values(Bill::query()->with(['lines' => fn ($line) => $line->where('subject_id', $listingId)])->whereNotNull('number')->where('kind', Kind::Listing)->whereIn('payer_id', Payer::query()->where('user_id', $owner->id)->select('id'))->whereHas('lines', fn ($line) => $line->where('subject_id', $listingId))->latest('id')->limit(20)->get()
            ->map(fn (Bill $one): array => ['id' => $one->id, 'number' => (string) $one->number, 'words' => (string) $one->lines->first()?->words, 'on' => ($one->paid_at ?? $one->created_at)->toIso8601String(), 'total' => $one->total, 'refunded' => $one->refunded, 'status' => $one->status])->all());
    }

    public function stop(User $user, int $listingId): void
    {
        DB::transaction(function () use ($user, $listingId): void {
            $plan = FeePlan::query()->where(['listing_id' => $listingId, 'owner_id' => $user->id])->whereIn('status', self::OPEN)->latest('id')->lockForUpdate()->first();

            if ($plan === null || $this->homes->isUnderOffer($listingId)) {
                throw ValidationException::withMessages(['package' => $plan === null ? 'This package has ended already.' : 'The home is under offer. Speak with your agent first.']);
            }

            $this->homes->letGo($listingId, true);
            $this->fees->close($plan->refresh());
            $this->audit->record('package.stopped', "listing:{$listingId}", after: ['plan' => $plan->id]);
        });
    }

    /** What the owner still pays when the home comes back, in cents. Never more than the whole fee. */
    public function rest(FeePlan $plan): int
    {
        return $plan->status !== 'stopped' || Rule::from($plan->rule)->byRate() ? 0 : max(0, $plan->total - (int) BillLine::query()->whereKey($plan->bill_line_id)->value('amount') - (int) $plan->parts()->where('status', '<>', 'dropped')->where('is_first', false)->sum('amount'));
    }

    /** Once a day: says when the end comes near, and ends what is over. */
    public function look(): int
    {
        $today = Product::today();
        $ended = 0;

        foreach ($this->open()->where('good_until', '<=', $today->addDays(30))->get() as $plan) {
            $left = (int) $today->diffInDays($plan->good_until);
            $step = $left <= 7 ? 7 : 30;

            if ($plan->told_days === null || $plan->told_days > $step) {
                $plan->update(['told_days' => $step]);
                $this->tell($plan, "package-end.{$plan->id}.{$step}", "Your package ends in {$left} days", 'Until then you can list your home again, also with another agent, at no new cost.', "The last day is {$plan->good_until?->format('j F Y')}. After that the home comes off the site, and a new package is needed.");
            }
        }

        foreach (FeePlan::query()->whereIn('status', self::OPEN)->where('good_until', '<', $today)->get() as $plan) {
            // A sale that is nearly done is not disturbed. It ends when the home is sold, or when it comes back on the market.
            if ($plan->owner_id !== null && $this->homes->isUnderOffer($plan->listing_id)) {
                continue;
            }

            DB::transaction(function () use ($plan): void {
                $this->fees->close($plan);
                $this->homes->letGo($plan->listing_id, $plan->owner_id !== null);
                $plan->owner_id === null || $this->tell($plan, "package-over.{$plan->id}", 'Your package has ended', 'The 12 months are over, so the home is off the site.', 'Do you still want to sell? Choose a new package, and the home is back at once.');
            });
            $ended++;
        }

        return $ended;
    }

    public function of(array $listingIds): array
    {
        return FeePlan::query()->whereIn('listing_id', $listingIds)->whereIn('status', self::OPEN)->orderBy('id')->get()->mapWithKeys(fn (FeePlan $one): array => [$one->listing_id => ['name' => (string) Product::query()->whereKey($one->product_id)->value('name'), 'byOwner' => $one->owner_id !== null, 'basic' => Rule::from($one->rule)->campaign?->isPlain() === true && $one->status === 'running', 'until' => $one->good_until?->toDateString(), 'days' => $this->days(), 'rest' => $this->rest($one), 'rate' => Rule::from($one->rule)->byRate() ? app(DayRate::class)->look($one) : null]])->all();
    }

    public function paid(int $listingId): ?string
    {
        $new = $this->prepaid([$listingId])[$listingId] ?? null;
        $old = $new === null ? ($this->ready([$listingId])[$listingId] ?? null) : null;

        // While a part is still to pay, the owner is asked, and says yes to that part.
        return $new?->product->name ?? ($old === null || $this->rest($old) > 0 ? null : (string) Product::query()->whereKey($old->product_id)->value('name'));
    }

    public function ownerMonths(): ?int
    {
        $features = app(Features::class);

        return $features->enabled('billing.on') && $features->enabled('billing.packages') && $features->enabled('module.sellers') ? $this->months() : null;
    }

    public function months(): int
    {
        return (int) $this->settings->get('billing.owner-months');
    }

    public function days(): int
    {
        return (int) $this->settings->get('billing.back-days');
    }

    /** @return Builder<FeePlan> packages of owners that can still be used, and were not paid back */
    private function open(): Builder
    {
        return FeePlan::query()->whereNotNull('owner_id')->whereIn('status', self::OPEN)->where('good_until', '>=', Product::today())
            ->whereIn('bill_line_id', BillLine::query()->select('id')->whereIn('bill_id', Bill::query()->select('id')->where(fn (Builder $any) => $any->where('total', 0)->orWhereColumn('refunded', '<', 'total'))));
    }

    /** @return Builder<FeePlan> */
    private function agents(int $listingId): Builder
    {
        return FeePlan::query()->where('listing_id', $listingId)->whereNull('owner_id')->whereIn('status', self::OPEN);
    }

    private function tell(FeePlan $plan, string $key, string $title, string $words, string $more): void
    {
        $user = User::query()->find($plan->owner_id);
        $address = $this->homes->addresses([$plan->listing_id])[$plan->listing_id] ?? '';
        $user === null || $this->notifier->tell($user, new Alert(AlertKind::Sale, $key, $title, "{$address}: {$words}", '/sell', new Letter($title, $title, $user->firstName(), [$address, $words, $more], button: 'See my home', link: url('/sell'), key: 'billing.package')));
    }
}
