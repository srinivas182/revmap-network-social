<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use App\Modules\Billing\Contracts\Packages;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Groups\Contracts\HomeGifts;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Rewards\Contracts\GivenAway;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * SRE gives a sum from its own part when a home is sold. Not from the seller, the agent or the people who shared.
 * The ledger holds the money, so the total that people see can never be typed.
 */
final readonly class Gifts implements HomeGifts
{
    /** A sale that brings SRE no money in this time gives nothing. */
    private const GIVE_UP = 60;

    public function __construct(private Ledger $ledger, private Settings $settings, private Features $features, private Packages $packages, private Receipts $receipts, private GivenAway $rewards, private OwnerHomes $homes, private HomeOwners $owners, private Notifier $notifier, private Audit $audit) {}

    /** Open only with a lawyer's name and a sum. */
    public function isOpen(): bool
    {
        return $this->features->enabled('module.groups') && $this->features->enabled('groups.gifts') && filled($this->settings->get('groups.gift-advice'));
    }

    /** In cents, for this home as it is now. */
    public function sum(?string $package): int
    {
        return $this->packages->gift($package) ?? (int) $this->settings->get('groups.gift') * 100;
    }

    public function of(int $listingId): ?array
    {
        $gift = Gift::query()->with('group')->where('shows', '<>', 'private')->find($listingId);

        // Nothing is said that is not true: a stopped group, a sum of zero, or gifts that are off.
        if ($gift === null || ! $gift->group->isLive() || $gift->status === 'none' || ($gift->status !== 'given' && ($gift->promised === 0 || ! $this->isOpen()))) {
            return null;
        }

        return ['name' => $gift->group->name, 'slug' => $gift->group->slug(), 'raised' => $gift->shows === 'total' ? max(0, $this->ledger->earned($gift->group->account_id)) : null, 'cents' => $gift->status === 'given' ? $gift->given : $gift->promised, 'status' => $gift->status];
    }

    public function choose(int $listingId, ?string $package, ?Group $group, string $shows, User $by): void
    {
        $now = Gift::query()->find($listingId);

        if ($now !== null && $now->status !== 'chosen') {
            throw ValidationException::withMessages(['group' => 'The home is sold, so this stays as it is.']);
        }

        if ($group === null) {
            $now?->delete();
        } else {
            // The sum the seller saw stays. Another group is a new choice, with the sum of today.
            $promised = $now !== null && $now->group_id === $group->id ? $now->promised : $this->sum($package);
            Gift::query()->updateOrCreate(['listing_id' => $listingId], ['group_id' => $group->id, 'user_id' => $by->id, 'shows' => $shows, 'promised' => $promised]);
        }

        $this->audit->record('gift.chosen', "listing:{$listingId}", after: ['group' => $group?->id, 'shows' => $shows]);
    }

    /** A package that has its own sum may give more. It never makes the promise smaller. */
    public function bought(int $listingId, string $package): void
    {
        $gift = Gift::query()->where('status', 'chosen')->find($listingId);
        $gift !== null && ($sum = $this->sum($package)) > $gift->promised && $gift->update(['promised' => $sum]);
    }

    public function moved(int $listingId, string $status): void
    {
        $gift = Gift::query()->with('group')->find($listingId);

        if ($gift === null || $gift->promised === 0 || ! in_array($gift->status, ['chosen', 'pending'], true)) {
            return;
        }

        if ($status === 'sold' && $gift->status === 'chosen') {
            $gift->update(['status' => 'pending', 'sold_at' => now()]);
            $this->post($gift, Account::Pending, $gift->promised, 'A home was sold');
        } elseif ($status !== 'sold' && $gift->status === 'pending') {
            $gift->update(['status' => 'chosen', 'sold_at' => null]);
            $this->post($gift, Account::Pending, 0, 'The sale did not go through');
        }
    }

    /** Each night: the days are over, and the money for the home is in. */
    public function run(): int
    {
        // A promise that was made stays pending while this is off, and is kept when it is on again.
        if (! $this->isOpen()) {
            return 0;
        }

        $done = 0;
        $days = (int) $this->settings->get('groups.gift-days');

        foreach (Gift::query()->with('group')->where('status', 'pending')->where('sold_at', '<=', now()->subDays($days))->orderBy('listing_id')->limit(500)->get() as $gift) {
            // A stopped group waits until a person at SRE has looked.
            if (! $gift->group->isLive()) {
                continue;
            }

            $kept = max(0, $this->receipts->forHome($gift->listing_id) - $this->rewards->forHome($gift->listing_id));
            $sum = min($gift->promised, intdiv($kept * (int) $this->settings->get('groups.gift-most'), 100));

            if ($sum === 0 && $gift->sold_at?->gt(now()->subDays(self::GIVE_UP))) {
                continue;
            }

            DB::transaction(function () use ($gift, $sum): void {
                $gift->update(['status' => $sum > 0 ? 'given' : 'none', 'given' => $sum, 'given_at' => now()]);
                $this->post($gift, Account::Ready, $sum, $sum > 0 ? 'A home was sold' : 'No money came in for this home');
            });
            $sum > 0 && $this->tell($gift);
            $done++;
        }

        return $done;
    }

    private function post(Gift $gift, Account $account, int $cents, string $words): void
    {
        // The group reads the suburb and never the street, and nothing when the seller keeps it private.
        $home = $this->homes->of([$gift->listing_id])[$gift->listing_id] ?? null;
        $about = $gift->shows === 'private' || $home === null || ! str_contains($home->address, ', ') ? $words : $words.', '.Str::afterLast($home->address, ', ');
        $this->ledger->stand("gift:{$gift->listing_id}", $cents === 0 ? [] : [new Balance($account, $cents, $gift->group->account_id, $about), new Balance(Account::Sre, -$cents)], 'gift', "Gift for home {$gift->listing_id} to {$gift->group->name}");
    }

    private function tell(Gift $gift): void
    {
        $money = '$'.number_format($gift->given / 100, $gift->given % 100 === 0 ? 0 : 2);
        $home = $this->homes->of([$gift->listing_id])[$gift->listing_id]->address ?? 'Your home';

        foreach (User::query()->whereKey($this->owners->of($gift->listing_id))->get() as $seller) {
            $title = "Your home gave {$money} to {$gift->group->name}";
            $this->notifier->tell($seller, new Alert(AlertKind::Sale, "gift.{$gift->listing_id}", $title, 'Thank you.', "/sell/homes/{$gift->listing_id}", new Letter($title, 'Your home did some good', $seller->firstName(), ["{$home} is sold, and SRE gave {$money} to {$gift->group->name}.", 'You paid nothing for it. Thank you for choosing them.'], button: 'See their page', link: url("/groups/{$gift->group->slug()}"), key: 'groups.gift')));
        }

        $this->notifier->tell($gift->group->account()->firstOrFail(), new Alert(AlertKind::Group, "gift.{$gift->listing_id}", "{$money} from a sold home", 'It is in the wallet of the group.', '/group'));
    }
}
