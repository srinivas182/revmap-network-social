<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Leads\Contracts\VisitLeads;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Settings\Settings;
use App\Platform\Support\SafeFiles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Every step of a round goes through here: it is checked, written in the record, and told to everyone it is about. */
final readonly class Deal
{
    public function __construct(private Notifier $notifier, private OpenTimes $homes, private HomeOwners $owners, private VisitLeads $leads, private ShareTrail $trail, private SafeFiles $files, private Settings $settings) {}

    /** @param array{ends: CarbonImmutable, late: bool, early: bool, shows: string, id: bool, terms: array{deposit: int, days: int, conditions: list<string>, note: string|null}, method?: string, type?: string, starts?: CarbonImmutable|null, helpers?: list<int>, legal?: array<string, string|null>|null, clock?: bool, tells?: bool} $with */
    public function open(VisitHome $home, User $by, array $with): Round
    {
        self::refuseIf($home->isRental || ! $home->isOpen, 'Offers are for homes that are for sale, and that people can see.', 'home');
        $method = $with['method'] ?? 'treaty';
        $type = $with['type'] ?? 'intent';
        // A tender is sealed, so nobody sees the others, and nobody is chosen before it closes.
        $with = [...$with, ...$method === 'tender' ? ['shows' => 'none', 'early' => false, 'late' => false] : [], ...$method === 'interest' && $with['shows'] === 'best' ? ['shows' => 'count'] : [], 'id' => $type === 'serious' || $type !== 'interest' && $with['id']];
        $state = State::ofAddress($home->fullAddress);
        self::refuseIf($state !== null && ! $state->is_open, "Offers are not open in {$state?->state}.", 'home');
        self::refuseIf($with['shows'] === 'best' && ! ($state->may_show_best ?? false), 'In this state buyers cannot see the highest price. Choose another option.', 'shows');
        self::refuseIf(Round::query()->where('listing_id', $home->id)->whereIn('status', ['open', 'agreed'])->exists(), 'This home takes offers already.', 'home');

        return DB::transaction(function () use ($home, $by, $with, $method, $type): Round {
            $round = Round::query()->create(['method' => $method, 'type' => $type, 'starts_at' => $with['starts'] ?? null, 'helpers' => $with['helpers'] ?? [], 'legal' => array_filter($with['legal'] ?? []) ?: null, 'has_clock' => $with['clock'] ?? true, 'tells' => $with['tells'] ?? true, 'listing_id' => $home->id, 'opened_by' => $by->id, 'ends_at' => $with['ends'], 'first_end' => $with['ends'], 'late_minutes' => $with['late'] ? (int) $this->settings->get('offers.late-minutes') : 0, 'late_hours' => (int) $this->settings->get('offers.late-hours'), 'may_lower' => (bool) $this->settings->get('offers.may-lower'), 'may_return' => (bool) $this->settings->get('offers.may-return'), 'may_end_early' => $with['early'], 'shows' => $with['shows'], 'needs_id' => $with['id'], 'terms' => $with['terms']]);
            $round->step('opened', 'Opened. '.implode(' ', Rules::of($round, $home->zone)), $this->whoIs($by, $home), $by->id);

            foreach (User::query()->whereKey($round->helpers)->get() as $helper) {
                $helper->id === $by->id || $this->tell($helper, $round, 'helper', 'You look after the offers of a home', "{$home->fullAddress}. {$by->name} chose you. You hear of each offer.", "/offers/{$round->id}");
            }

            foreach ($this->sellers($home->id) as $seller) {
                $seller->id === $by->id || $this->tell($seller, $round, 'opened', 'Your home takes offers now', "{$home->fullAddress}. You see each offer the moment it comes.", "/offers/{$round->id}");
            }

            return $round;
        });
    }

    /**
     * The first offer of a buyer, or a better one.
     *
     * @param  array{price: int, deposit: int, days: int, conditions: list<string>, words: string|null}  $with  price in cents
     * @param  list<UploadedFile>  $papers
     * @param  array<string, string|null>|null  $legal  the conveyancer of the buyer
     */
    public function offer(int $roundId, User $buyer, array $with, string $agreed, array $papers = [], ?array $legal = null): Offer
    {
        return DB::transaction(function () use ($roundId, $buyer, $with, $agreed, $papers, $legal): Offer {
            $round = Round::query()->lockForUpdate()->findOrFail($roundId);
            $home = $this->home($round);
            self::refuseIf($round->isSoon(), 'Offers are not open yet.');
            self::refuseIf(! $round->takesOffers() || ! $home->isOpen, 'Offers are closed.');
            self::refuseIf($this->isHost($buyer, $home), 'You sell this home, so you cannot offer for it.');
            $offer = $round->offers()->with('versions')->where('user_id', $buyer->id)->first();
            self::refuseIf($offer !== null && $offer->status !== 'in' && ! ($offer->status === 'back' && $round->may_return), 'You took your offer back, so you cannot offer again in this round.');
            self::refuseIf(array_diff($with['conditions'], $round->terms['conditions']) !== [], 'The seller does not take this condition.', 'conditions');
            self::refuseIf($round->needs_id && $papers === [] && $offer?->id_files === null, 'Add a photo of your ID.', 'papers');

            self::refuseIf($round->type === 'serious' && blank($legal['name'] ?? null) && $offer?->legal === null, 'Add the name of your conveyancer or lawyer.', 'legal.name');

            if ($offer !== null) {
                $last = $offer->now();
                self::refuseIf(! $round->may_lower && $offer->status === 'in' && $with['price'] < $last->price, 'Your price cannot go down. It was '.Version::money($last->price).'.', 'price');
                self::refuseIf($papers === [] && $offer->status === 'in' && $with === ['price' => $last->price, 'deposit' => $last->deposit, 'days' => $last->settle_days, 'conditions' => $last->conditions, 'words' => $last->words], 'Nothing has changed yet.', 'price');
            }

            $isNew = $offer === null;
            $offer?->status === 'back' && $offer->update(['status' => 'in']);
            $offer ??= $round->offers()->create(['user_id' => $buyer->id, 'number' => 1 + (int) $round->offers()->max('number'), 'person' => ['name' => $buyer->name, 'email' => $buyer->email, 'phone' => $buyer->phone], 'agreed' => $agreed, 'flag' => $this->doubt($buyer, $home)]);

            if ($papers !== []) {
                $this->files->drop($offer->id_files ?? []);
                $offer->update(['id_files' => $this->files->store('offers', $papers), 'id_at' => now()]);
            }

            filled($legal['name'] ?? null) && $offer->update(['legal' => array_filter($legal)]);
            $version = $offer->versions()->create(['price' => $with['price'], 'deposit' => $with['deposit'], 'settle_days' => $with['days'], 'conditions' => $with['conditions'], 'words' => $with['words'], 'at' => now()]);
            $offer->load('versions');
            $round->step($isNew ? 'offered' : 'improved', "Buyer {$offer->number}: {$version->inWords()}.", 'buyer', $buyer->id, $offer);
            $this->maybeLater($round, $home);
            $isNew && $offer->update(['lead_id' => $this->leads->note($home->id, ['name' => $buyer->name, 'email' => $buyer->email, 'phone' => $buyer->phone], $buyer->id, 'offer', $version->inWords(), $agreed, ['contract'], true)]);
            $price = Version::money($version->price);
            $this->tellHosts($round, $home, "offer.{$version->id}", $isNew ? "New offer: {$price}" : "Better offer: {$price}", "{$offer->name()}, {$home->fullAddress}", $buyer->id);

            // The others hear the same thing at the same moment, and only what the rules let them see.
            if ($round->tells && $round->shows !== 'none' && $offer->isSeen()) {
                $this->tellBuyers($round, "round.{$round->id}.others", $isNew ? 'Someone else made an offer' : 'An offer got better', $home->address, except: $offer->id, always: "{$version->id}");
            }

            return $offer;
        });
    }

    public function takeBack(Offer $offer, User $buyer): void
    {
        DB::transaction(function () use ($offer, $buyer): void {
            $round = Round::query()->lockForUpdate()->findOrFail($offer->round_id);
            $offer->refresh();
            self::refuseIf(! $offer->stands() || in_array($round->status, ['done', 'stopped'], true), 'This offer has ended already.');
            $wasChosen = $offer->status === 'chosen';
            $offer->update(['status' => 'back']);
            $round->proposed_id === $offer->id && $round->update(['proposed_id' => null]);
            $round->step('back', "Buyer {$offer->number} took the offer back.", 'buyer', $buyer->id, $offer);
            $wasChosen && $this->again($round);
            $home = $this->home($round);
            $this->tellHosts($round, $home, "back.{$offer->id}", 'An offer was taken back', "{$offer->name()}, {$home->fullAddress}", $buyer->id);
        });
    }

    /** The agent thinks this is the one. The seller decides. */
    public function propose(Round $round, Offer $offer, User $by): void
    {
        $home = $this->home($round);
        $this->checkChoice($round, $offer);
        $round->update(['proposed_id' => $offer->id]);
        $round->step('proposed', "The agent suggests buyer {$offer->number}.", 'agent', $by->id, $offer);

        foreach ($this->sellers($home->id) as $seller) {
            $this->tell($seller, $round, "proposed.{$offer->id}", 'Your agent suggests an offer', Version::money($offer->now()->price).' for '.$home->fullAddress.'. You decide.', "/offers/{$round->id}");
        }
    }

    /** The seller says yes, here or in writing to the agent. */
    public function choose(Round $round, Offer $offer, User $by, ?string $how): void
    {
        DB::transaction(function () use ($round, $offer, $by, $how): void {
            $round = Round::query()->lockForUpdate()->findOrFail($round->id);
            $offer->refresh();
            $home = $this->home($round);
            $isSeller = $this->owners->sells($by->id, $home->id);
            $this->checkChoice($round, $offer);
            self::refuseIf(! $isSeller && $this->sellers($home->id) !== [], 'The seller is on SRE and must say yes here.');
            self::refuseIf(! $isSeller && blank($how), 'Tell how the seller said yes, such as: by email on 3 March.', 'how');
            $offer->update(['status' => 'chosen']);
            $round->update(['status' => 'agreed', 'chosen_id' => $offer->id, 'chosen_at' => now(), 'chosen_by' => $by->id, 'how' => $isSeller ? null : $how, 'proposed_id' => null]);
            $round->step('chosen', $isSeller ? "The seller says yes to buyer {$offer->number}." : "The seller says yes to buyer {$offer->number}. The agent wrote: {$how}", $isSeller ? 'seller' : 'agent', $by->id, $offer);
            $price = Version::money($offer->now()->price);
            $offer->user === null || $this->tell($offer->user, $round, "chosen.{$offer->id}", 'The seller says yes to your offer', "{$price} for {$home->address}. Next comes the contract.", "/offers/{$round->id}", ["The seller says yes to your offer of {$price} for {$home->address}.", ...($round->legal === null ? [] : ['The conveyancer of the seller: '.implode(', ', array_filter($round->legal)).'.']), 'This is not a contract yet. '.Str::ucfirst($home->host).' sends you the contract. Ask a lawyer or conveyancer to read it before you sign.']);
            $this->tellBuyers($round, "round.{$round->id}.chosen.{$offer->id}", 'The seller chose another offer', "{$home->address}. Your offer stays here in case it does not go ahead. You can take it back.", $offer->id);
            $this->tellHosts($round, $home, "chosen.{$offer->id}", "The seller says yes to {$offer->name()}", "{$price}, {$home->fullAddress}. Now send the contract.", $by->id);
        });
    }

    /** The contract did not happen. The other offers still stand. */
    public function fell(Round $round, User $by, string $reason): void
    {
        DB::transaction(function () use ($round, $by, $reason): void {
            $round = Round::query()->lockForUpdate()->findOrFail($round->id);
            self::refuseIf($round->status !== 'agreed', 'No offer is chosen.');
            $home = $this->home($round);
            $offer = $round->offers()->with(['versions', 'user'])->findOrFail($round->chosen_id);
            $offer->update(['status' => 'out']);
            $round->step('fell', "It did not go ahead with buyer {$offer->number}: {$reason}", $this->whoIs($by, $home), $by->id, $offer);
            $offer->user === null || $this->tell($offer->user, $round, "fell.{$offer->id}", 'It does not go ahead', "{$home->address}: {$reason}", "/offers/{$round->id}");
            $this->again($round);
        });
    }

    /** Both signed the contract. */
    public function finish(Round $round, User $by): void
    {
        DB::transaction(function () use ($round, $by): void {
            $round = Round::query()->lockForUpdate()->findOrFail($round->id);
            self::refuseIf($round->status !== 'agreed', 'First the seller says yes to an offer.');
            $home = $this->home($round);
            $this->close($round, 'done', 'signed', 'The contract is signed.', $this->whoIs($by, $home), $by->id);
            $this->tellBuyers($round, "round.{$round->id}.done", 'This home has a buyer', "{$home->address}. Thank you for your offer.", $round->chosen_id);
            $round->offers()->where('status', 'in')->update(['status' => 'out']);
        });
    }

    public function stop(Round $round, ?User $by, string $reason): void
    {
        DB::transaction(function () use ($round, $by, $reason): void {
            $round = Round::query()->lockForUpdate()->findOrFail($round->id);

            if (in_array($round->status, ['done', 'stopped'], true)) {
                return;
            }

            $home = $this->homes->home($round->listing_id);
            $this->close($round, 'stopped', 'stopped', "Stopped: {$reason}", $by === null || $home === null ? 'clock' : $this->whoIs($by, $home), $by?->id);
            $this->tellBuyers($round, "round.{$round->id}.stopped", 'Offers for this home have stopped', trim(($home->address ?? '').". {$reason}", '. '));
            $round->offers()->whereIn('status', ['in', 'chosen'])->update(['status' => 'out']);
        });
    }

    /** More time for everyone. It never gets shorter, so nobody is too late by surprise. */
    public function later(Round $round, CarbonImmutable $end, User $by): void
    {
        DB::transaction(function () use ($round, $end, $by): void {
            $round = Round::query()->lockForUpdate()->findOrFail($round->id);
            $home = $this->home($round);
            self::refuseIf($round->status !== 'open', 'Offers are closed.', 'day');
            self::refuseIf($end->lte($round->ends_at) || $end->isPast(), 'Choose a time after the one it has now.', 'day');
            $wasClosed = ! $round->takesOffers();
            $round->update(['ends_at' => $end, 'first_end' => $end, 'told_end_at' => null, 'proposed_id' => null]);
            $words = $end->setTimezone($home->zone)->format('l j F, g:i a');
            $round->step($wasClosed ? 'again' : 'later', $wasClosed ? "Everyone may give a last and best offer until {$words}." : "The end moved to {$words}.", $this->whoIs($by, $home), $by->id);
            $this->tellBuyers($round, "round.{$round->id}.end.{$end->getTimestamp()}", $wasClosed ? 'Give your last and best offer' : 'You have more time', "{$home->address}, until {$words}. Everyone got this message at the same time.");
        });
    }

    /** SRE looked, and the offer is real. */
    public function clear(Offer $offer, User $by, bool $isReal, string $reason): void
    {
        DB::transaction(function () use ($offer, $by, $isReal, $reason): void {
            abort_if($offer->flag === null || $offer->cleared_at !== null || $offer->user_id === $by->id, 409);
            $offer->update($isReal ? ['cleared_by' => $by->id, 'cleared_at' => now()] : ['cleared_by' => $by->id, 'cleared_at' => now(), 'status' => 'out']);
            $offer->round->step('checked', ($isReal ? "SRE looked at buyer {$offer->number}, and the offer counts" : "SRE took the offer of buyer {$offer->number} out").": {$reason}", 'sre', $by->id, $offer);
            $isReal || $offer->round->chosen_id !== $offer->id || $this->again($offer->round);
        });
    }

    /** Runs each minute: tells people that it ends soon, or has ended. */
    public function tick(): int
    {
        $done = 0;

        foreach (Round::query()->where('status', 'open')->whereNull('told_end_at')->where('ends_at', '<=', now())->orderBy('id')->limit(200)->get() as $round) {
            $home = $this->homes->home($round->listing_id);
            $round->update(['told_end_at' => now()]);
            $count = $round->offers()->where('status', 'in')->count();
            $round->step('ended', $count === 1 ? 'Offers closed, with 1 offer.' : "Offers closed, with {$count} offers.", 'clock');

            if ($home !== null) {
                $end = $round->ends_at->getTimestamp();
                $this->tellHosts($round, $home, "ended.{$end}", $count === 0 ? 'Offers closed, and nobody offered' : "Offers closed: {$count} to choose from", $home->fullAddress);
                $this->tellBuyers($round, "round.{$round->id}.ended.{$end}", 'Offers are closed', "{$home->address}. The seller chooses now, and you hear it from us.");
            }

            $done++;
        }

        foreach (Round::query()->where('status', 'open')->whereBetween('ends_at', [now(), now()->addDay()])->where('created_at', '<', now()->subDay())->limit(500)->get() as $round) {
            $home = $this->homes->home($round->listing_id);
            $home === null || $this->tellBuyers($round, "round.{$round->id}.soon.{$round->first_end->getTimestamp()}", 'Offers close within a day', $home->address);
        }

        return $done;
    }

    /** ID is for the sale and nothing else. */
    public function forget(): int
    {
        $old = Offer::query()->whereNotNull('id_files')->whereNull('id_gone_at')->whereHas('round', fn (Builder $one) => $one->where('closed_at', '<', now()->subDays((int) $this->settings->get('offers.id-days'))))->limit(500)->get();
        $old->each($this->dropId(...));

        return $old->count();
    }

    public function dropId(Offer $offer): void
    {
        $this->files->drop($offer->id_files ?? []);
        $offer->update(['id_files' => null, 'id_gone_at' => now()]);
        $offer->round->step('id-gone', "The ID of buyer {$offer->number} is deleted.", 'clock', offer: $offer);
    }

    /** @return list<User> */
    public function sellers(int $listingId): array
    {
        return array_values(User::query()->whereKey($this->owners->of($listingId))->get()->all());
    }

    private function checkChoice(Round $round, Offer $offer): void
    {
        self::refuseIf($round->status !== 'open', 'An offer is chosen already, or this has ended.');
        self::refuseIf(! $round->may_end_early && $round->takesOffers(), 'The rules say that nobody is chosen before it closes.');
        self::refuseIf($offer->status !== 'in', 'This offer has ended.');
        self::refuseIf(! $offer->isSeen(), 'SRE must look at this offer first.');
    }

    private function again(Round $round): void
    {
        $home = $this->home($round);
        $round->update(['status' => 'open', 'chosen_id' => null, 'chosen_at' => null, 'chosen_by' => null, 'how' => null]);
        $this->tellBuyers($round, "round.{$round->id}.again.".now()->getTimestamp(), 'The seller chooses again', "{$home->address}. Your offer still stands.");
    }

    private function close(Round $round, string $status, string $kind, string $words, string $who, ?int $by): void
    {
        $round->update(['status' => $status, 'closed_at' => now(), 'proposed_id' => null]);
        $round->step($kind, $words, $who, $by);
    }

    private function maybeLater(Round $round, VisitHome $home): void
    {
        $end = now()->toImmutable()->addMinutes($round->late_minutes);
        $most = $round->first_end->addHours($round->late_hours);
        $end = $end->min($most);

        if ($round->late_minutes === 0 || $end->lte($round->ends_at)) {
            return;
        }

        $round->update(['ends_at' => $end]);
        $words = $end->setTimezone($home->zone)->format('g:i a');
        $round->step('late', "An offer came in the last minutes, so everyone has until {$words}.", 'clock');
        $this->tellBuyers($round, "round.{$round->id}.late.{$end->getTimestamp()}", "You have until {$words}", "{$home->address}. An offer came in the last minutes.");
    }

    /** Something looks like an offer that is not real. A person looks; nothing is refused by itself. */
    private function doubt(User $buyer, VisitHome $home): ?string
    {
        $same = $this->trail->sharesDeviceWith($buyer->id);

        return match (true) {
            array_intersect($same, $this->owners->of($home->id)) !== [] => 'The buyer used the same browser as the seller.', $home->agentId !== null && in_array($home->agentId, $same, true) => 'The buyer used the same browser as the agent.', default => null,
        };
    }

    private function isHost(User $user, VisitHome $home): bool
    {
        return $user->id === $home->agentId || Round::query()->where('listing_id', $home->id)->whereIn('status', ['open', 'agreed'])->whereJsonContains('helpers', $user->id)->exists() || $this->owners->sells($user->id, $home->id);
    }

    private function whoIs(User $by, VisitHome $home): string
    {
        return $this->owners->sells($by->id, $home->id) ? 'seller' : 'agent';
    }

    private function home(Round $round): VisitHome
    {
        return $this->homes->home($round->listing_id) ?? abort(404);
    }

    private function tellHosts(Round $round, VisitHome $home, string $key, string $title, string $words, ?int $except = null): void
    {
        $agent = $home->agentId === null ? null : User::query()->find($home->agentId);

        foreach (collect([$agent, ...User::query()->whereKey($round->helpers)->get()->all(), ...$this->sellers($home->id)])->filter()->unique('id') as $one) {
            $one->id === $except || $this->tell($one, $round, $key, $title, $words, "/offers/{$round->id}");
        }
    }

    private function tellBuyers(Round $round, string $key, string $title, string $words, ?int $except = null, string $always = ''): void
    {
        foreach ($round->offers()->with('user')->where('status', 'in')->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except))->get() as $one) {
            $one->user === null || $this->notifier->tell($one->user, new Alert(AlertKind::Offer, trim("{$key}.{$always}", '.'), $title, $words, "/offers/{$round->id}"));
        }
    }

    /** @param list<string>|null $lines */
    private function tell(User $user, Round $round, string $key, string $title, string $words, string $link, ?array $lines = null): void
    {
        $this->notifier->tell($user, new Alert(AlertKind::Offer, "round.{$round->id}.{$key}", $title, $words, $link, $lines === null ? null : new Letter($title, $title, $user->firstName(), $lines, button: 'Open it', link: url($link), key: 'offers.news')));
    }

    private static function refuseIf(bool $when, string $words, string $field = 'offer'): void
    {
        if ($when) {
            throw ValidationException::withMessages([$field => $words]);
        }
    }
}
