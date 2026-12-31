<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use App\Models\User;
use App\Modules\Billing\Contracts\Order;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Rewards\Contracts\BonusPlan;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What can be bought for a home, what it does, and what happens when it is paid. */
final readonly class Shop
{
    public const OFF = 'The home is off the market.';

    public function __construct(private Till $till, private BonusPlan $plan, private PublicHomes $homes, private Effect $effect, private Notifier $notifier, private OpenTimes $times, private Settings $settings, private Raises $raises) {}

    /** Something is on sale. Without it nobody is sent to an empty page. */
    public function isOpen(): bool
    {
        return $this->raises->isOn() || $this->till->shelf('boost') !== [] || $this->till->shelf('featured') !== [];
    }

    /**
     * Said in full before anyone pays.
     *
     * @return array{boosts: list<array<string, mixed>>, featured: list<array<string, mixed>>, now: array{place: int|null, of: int|null, people: float, asks: float}, running: list<string>, until: array<string, string>}
     */
    public function shelf(PublicHome $home): array
    {
        $near = fn (string $kind): int => Boost::live()->where(['kind' => $kind, 'postcode' => $home->postcode])->where('listing_id', '<>', $home->id)->count();
        $others = $near('featured');
        $before = $this->effect->before($home->id, CarbonImmutable::parse($home->since));

        return [
            'boosts' => array_values(array_filter(array_map(function (array $one) use ($home): ?array {
                $price = $this->till->price($one['id'], null, $home->postcode);
                $raise = $price === null ? null : $this->plan->raise($price - (int) round($price / 11), $price, "{$home->state} {$home->postcode}", true, $home->id);

                return $price === null ? null : ['id' => $one['id'], 'name' => $one['name'], 'price' => $price, 'days' => (int) $one['rule']['days'], 'raise' => $raise];
            }, $this->till->shelf('boost')))),
            'featured' => array_values(array_filter(array_map(function (array $one) use ($home, $others): ?array {
                $price = $this->till->price($one['id'], null, $home->postcode);

                return $price === null ? null : ['id' => $one['id'], 'name' => $one['name'], 'price' => $price, 'days' => (int) $one['rule']['days'], 'share' => intdiv(100, $others + 1), 'full' => $others >= (int) $this->settings->get('boosts.featured-most')];
            }, $this->till->shelf('featured')))),
            'now' => $before, 'running' => array_values(Boost::live()->where('listing_id', $home->id)->pluck('kind')->unique()->all()), 'until' => Boost::live()->where('listing_id', $home->id)->groupBy('kind')->selectRaw('kind, max(ends_at) as ends')->pluck('ends', 'kind')->map(fn (mixed $one): string => CarbonImmutable::parse((string) $one)->toIso8601String())->all(), 'top' => (int) $this->settings->get('boosts.top'), 'others' => $near('boost'), 'featuredOthers' => $others,
        ];
    }

    public function buy(User $user, ?RoleContext $role, PublicHome $home, int $productId): string
    {
        $shelf = $this->shelf($home);
        $kind = in_array($productId, array_column($shelf['boosts'], 'id'), true) ? 'boost' : 'featured';
        $one = collect([...$shelf['boosts'], ...$shelf['featured']])->firstWhere('id', $productId) ?? throw ValidationException::withMessages(['order' => 'This is not on sale any more.']);
        $problem = match (true) {
            in_array($kind, $shelf['running'], true) => 'This runs for the home already. You pay for it once.', ($one['full'] ?? false) => 'All places in this postcode are taken. Try again in a few days.', $home->market !== 'buy' && $home->market !== 'rent' || $home->status === 'early_access' => 'This is for homes that everyone can see now.', default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['order' => $problem]);
        }

        return $this->till->buy($user, $role, [new Order($productId, $home->id, (string) $home->card['address'], postcode: $home->postcode)], "/boosts?home={$home->id}");
    }

    /** @param array{product: int|null, name: string, subject: int|null, amount: int, days: int, raise?: int, base?: int|null} $line */
    public function start(string $kind, array $line, int $billId, ?int $userId): void
    {
        $home = $line['subject'] === null ? null : $this->homes->find($line['subject']);

        if ($line['subject'] === null || Boost::query()->where(['bill_id' => $billId, 'listing_id' => $line['subject'], 'kind' => $kind])->exists()) {
            return;
        }

        // Someone paid while the home went off the site. Nothing runs, and SRE hears that it owes the money.
        if ($home === null) {
            Boost::query()->create(['listing_id' => $line['subject'], 'kind' => $kind, 'user_id' => $userId, 'bill_id' => $billId, 'name' => $line['name'], 'paid' => $line['amount'], 'postcode' => '', 'starts_at' => now(), 'ends_at' => now(), 'ended_why' => 'The home was not on the site any more, so SRE gives the money back.', 'told_at' => now(), 'is_owed' => true, 'before' => ['place' => null, 'of' => null, 'people' => 0.0, 'asks' => 0.0, 'days' => 1]]);

            return;
        }

        $raise = $line['raise'] ?? null;

        if ($raise !== null) {
            $days = (int) $this->settings->get('boosts.days');
            Boost::query()->create(['listing_id' => $home->id, 'kind' => $kind, 'user_id' => $userId, 'bill_id' => $billId, 'name' => 'SNB up by $'.number_format($raise), 'paid' => $line['amount'], 'raise' => $raise, 'base' => $line['base'] ?? null, 'postcode' => $home->postcode, 'starts_at' => now(), 'ends_at' => $days === 0 ? Boost::always() : now()->addDays($days), 'before' => $this->effect->before($home->id, CarbonImmutable::parse($home->since))]);
            $this->effect->mark($home->id);

            return;
        }

        // Paid twice by two people in one office: the second one runs after the first.
        $from = Boost::live()->where(['listing_id' => $home->id, 'kind' => $kind])->max('ends_at');
        $start = $from === null ? now()->toImmutable() : CarbonImmutable::parse($from);
        Boost::query()->create(['listing_id' => $home->id, 'kind' => $kind, 'user_id' => $userId, 'bill_id' => $billId, 'name' => $line['name'], 'paid' => $line['amount'], 'postcode' => $home->postcode, 'starts_at' => $start, 'ends_at' => $start->addDays(max(1, $line['days'])), 'before' => $this->effect->before($home->id, CarbonImmutable::parse($home->since))]);
        $this->effect->mark($home->id);
    }

    /** An agent took the home off by mistake and brought it back within the days for that: a paid raise goes on. */
    public function goOn(int $listingId): void
    {
        $keeps = (int) $this->settings->get('boosts.days');
        $some = Boost::query()->where(['listing_id' => $listingId, 'ended_why' => self::OFF])->whereNotNull('raise')->where('ends_at', '>=', now()->subDays((int) $this->settings->get('billing.back-days')))->get();

        foreach ($some as $one) {
            $one->update(['ends_at' => $keeps === 0 ? Boost::always() : $one->starts_at->addDays($keeps), 'ended_why' => null, 'told_at' => null]);
        }
    }

    /**
     * The home is sold or taken off, or the money went back.
     *
     * @param  Builder<Boost>  $which
     */
    public function end(Builder $which, string $why): void
    {
        (clone $which)->where('ends_at', '>', now())->update(['ends_at' => now(), 'ended_why' => $why, 'told_at' => now()]);
    }

    /** Each few minutes: marks the place of each home once a day, and tells people what it did when it is over. */
    public function tick(): int
    {
        $marked = DB::table('home_ranks')->where('day', today()->toDateString())->pluck('listing_id')->all();
        Boost::live()->whereNotIn('listing_id', $marked)->limit(2000)->pluck('listing_id')->unique()->each(fn (int $id) => $this->effect->mark($id));
        $done = 0;

        foreach (Boost::query()->with('user')->whereNull('told_at')->where('ends_at', '<=', now())->orderBy('id')->limit(200)->get() as $boost) {
            $boost->update(['told_at' => now()]);
            $effect = $this->effect->of($boost);
            $again = $this->again($boost, $effect['verdict']);
            $address = $this->times->home($boost->listing_id)->fullAddress ?? 'Your home';
            $title = "What {$boost->name} did for {$address}";
            $lines = [$effect['words'], $again ? 'So you get the same days again, for free. They have started.' : 'You see each day on the page. Other things change too, such as the season and the price, so it is not proof.'];
            $boost->user === null || $this->notifier->tell($boost->user, new Alert(AlertKind::Home, "boost.{$boost->id}", $title, $effect['words'], "/boosts/{$boost->id}", new Letter($title, 'Your results', $boost->user->firstName(), $lines, button: 'See each day', link: url("/boosts/{$boost->id}"), key: 'boosts.results')));
            $done++;
        }

        return $done;
    }

    /** Once, and only for a home that people can still see. */
    private function again(Boost $boost, string $verdict): bool
    {
        if ($verdict !== 'less' || $boost->again_of !== null || $boost->paid === 0 || $boost->raise !== null || ! $this->settings->get('boosts.again') || ! in_array($this->homes->find($boost->listing_id)?->market, ['buy', 'rent'], true)) {
            return false;
        }

        $length = (int) $boost->starts_at->diffInMinutes($boost->ends_at);
        Boost::query()->create([...$boost->only(['listing_id', 'kind', 'user_id', 'name', 'postcode', 'before', 'paid']), 'bill_id' => null, 'again_of' => $boost->id, 'starts_at' => now(), 'ends_at' => now()->addMinutes($length)]);

        return true;
    }
}
