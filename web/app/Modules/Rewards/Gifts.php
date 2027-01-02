<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Modules\Sellers\Contracts\SellerPays;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Nobody earned the bonus of a home, and it is paid all the same. The seller chooses the community group, and never SRE.
 * It is a gift from the seller and SRE together (Wes, 2 January 2027).
 */
final readonly class Gifts
{
    /** Days after the first message. After the last one a person at SRE calls. */
    public const REMIND = [3, 7];

    public function __construct(private HomeOwners $owners, private SellerPays $sellers, private GroupAccounts $groups, private OpenTimes $homes, private Notifier $notifier, private Messenger $messenger) {}

    /** @return Collection<int, Reward> the parts of this home that wait for a group */
    public function pots(int $listingId): Collection
    {
        return Reward::query()->with('source.rule')->where('status', 'check')->where('who', Who::Sharer)->whereNull('user_id')->whereJsonContains('flags', 'nobody')->whereHas('source', fn ($source) => $source->where(['kind' => 'listing', 'subject_id' => $listingId]))->orderBy('id')->get();
    }

    public function money(int $listingId): int
    {
        return (int) $this->pots($listingId)->sum(fn (Reward $one): int => $one->left());
    }

    public function open(int $listingId): ?GiftAsk
    {
        return GiftAsk::query()->where('listing_id', $listingId)->whereNull('given_at')->latest('id')->first();
    }

    /** Runs by the clock: asks the seller of each such home, and reminds them. */
    public function look(): int
    {
        $homes = Source::query()->where('kind', 'listing')->whereHas('rewards', fn ($reward) => $reward->where('status', 'check')->whereNull('user_id')->whereJsonContains('flags', 'nobody'))->distinct()->limit(500)->pluck('subject_id');
        $sent = 0;

        foreach ($homes as $home) {
            rescue(function () use ($home, &$sent): void {
                $ask = $this->open((int) $home) ?? GiftAsk::query()->create(['listing_id' => (int) $home, 'token' => Str::random(40)]);

                if ($ask->asked_at === null) {
                    $sent += (int) $this->send($ask, 'new');
                } elseif ($ask->chosen_at === null && $ask->wish === null && isset(self::REMIND[$ask->reminders]) && $ask->asked_at->addDays(self::REMIND[$ask->reminders])->isPast()) {
                    $ask->increment('reminders');
                    $sent += (int) $this->send($ask, "again-{$ask->reminders}");
                }
            });
        }

        return $sent;
    }

    /** @return bool false when we know no seller of this home */
    public function send(GiftAsk $ask, string $what): bool
    {
        $people = User::query()->whereKey($this->owners->of($ask->listing_id))->whereNull('suspended_at')->get();
        $email = $ask->email ?? ($this->sellers->sellers([$ask->listing_id])[$ask->listing_id]['email'] ?? null);

        if ($people->isEmpty() && blank($email)) {
            return false;
        }

        $money = Reward::money($this->money($ask->listing_id));
        $home = (string) ($this->homes->home($ask->listing_id)->fullAddress ?? 'your home');
        $title = $what === 'new' ? 'Choose who gets a gift from your sale' : 'Your gift still waits for you';
        $link = "/gift/{$ask->token}";
        $letter = fn (string $name): Letter => new Letter($title, $title, $name, ["A part of the fee for {$home} was for people who share it. This time nobody did enough to earn it, so we want to give this {$money} to a community group.", 'You choose the group: a club, a school or a charity that you like. The gift is from you and from us, together. It costs you nothing.'], button: 'Choose a group', link: url($link), key: 'rewards.gift');

        foreach ($people as $one) {
            $this->notifier->tell($one, new Alert(AlertKind::Sale, "gift.{$ask->id}.{$what}", $title, "{$money} for a community group of your choice", $link, $letter($one->firstName()), isEmailed: true));
        }

        $people->isEmpty() && $this->messenger->email((string) $email, $letter('there'));
        $ask->asked_at === null && $ask->update(['asked_at' => now(), 'email' => $people->isEmpty() ? $email : $ask->email]);

        return true;
    }

    /** @return list<array{account: int, name: string, suburb: string|null, isNear: bool}> */
    public function groups(int $listingId): array
    {
        return $this->groups->near((string) $this->homes->home($listingId)?->fullAddress);
    }

    /** HQ agrees to what the seller chose. Every part of this home goes there. */
    public function give(GiftAsk $ask, Engine $engine, string $reason, User $by): void
    {
        $account = (int) $ask->account_id;
        $from = filled($ask->name) ? "{$ask->name} and Social Real Estate" : 'the seller and Social Real Estate';
        DB::transaction(function () use ($ask, $engine, $reason, $by, $account, $from): void {
            $this->pots($ask->listing_id)->each(fn (Reward $pot) => $engine->give($pot, $account, "A gift from {$from}. The seller chose your group.", $reason, $by));
            $ask->update(['given_at' => now()]);
        });
        $group = User::query()->whereKey($account)->value('name');
        $title = "{$group} has your gift";

        foreach (User::query()->whereKey($this->owners->of($ask->listing_id))->get() as $one) {
            $this->notifier->tell($one, new Alert(AlertKind::Sale, "gift.{$ask->id}.given", $title, 'Thank you. It is from you and from us, together.', "/gift/{$ask->token}"));
        }
    }
}
