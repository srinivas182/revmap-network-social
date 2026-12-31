<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use App\Models\User;
use App\Modules\Leads\Contracts\VisitLeads;
use App\Modules\Listings\Contracts\HomeStages;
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
    public function __construct(private Notifier $notifier, private OpenTimes $homes, private HomeOwners $owners, private VisitLeads $leads, private ShareTrail $trail, private SafeFiles $files, private Settings $settings, private HomeStages $stages) {}

    /** @param array{ends: CarbonImmutable, late: bool, early: bool, shows: string, id: bool, terms: array{deposit: int, days: int, conditions: list<string>, note: string|null}, method?: string, type?: string, starts?: CarbonImmutable|null, helpers?: list<int>, legal?: array<string, string|null>|null, clock?: bool, tells?: bool, options?: array<string, mixed>|null} $with */
    public function open(VisitHome $home, User $by, array $with): Round
    {
        self::refuseIf($home->isRental || ! $home->isOpen, 'Offers are for homes that are for sale, and that people can see.', 'home');
        [$with, $options] = self::arrange($home, $with);
        [$method, $type] = [$with['method'], $with['type']];
        self::refuseIf(Round::query()->where('listing_id', $home->id)->whereIn('status', ['open', 'agreed'])->exists(), 'This home takes offers already.', 'home');

        return DB::transaction(function () use ($home, $by, $with, $method, $type, $options): Round {
            $round = Round::query()->create(['options' => $options?->toArray(), 'method' => $method, 'type' => $type, 'starts_at' => $with['starts'] ?? null, 'helpers' => $with['helpers'] ?? [], 'legal' => array_filter((array) ($with['legal'] ?? [])) ?: null, 'has_clock' => $with['clock'] ?? true, 'tells' => $with['tells'] ?? true, 'listing_id' => $home->id, 'opened_by' => $by->id, 'ends_at' => $with['ends'], 'first_end' => $with['ends'], 'late_minutes' => $with['late'] ? (int) $this->settings->get('offers.late-minutes') : 0, 'late_hours' => (int) $this->settings->get('offers.late-hours'), 'may_lower' => (bool) $this->settings->get('offers.may-lower'), 'may_return' => (bool) $this->settings->get('offers.may-return'), 'may_end_early' => $with['early'], 'shows' => $with['shows'], 'needs_id' => $with['id'], 'terms' => $with['terms']]);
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
     * The rules that belong together, for a new campaign and for one that nobody joined yet.
     *
     * @param  array<string, mixed>  $with
     * @return array{array<string, mixed>, Options|null}
     */
    private static function arrange(VisitHome $home, array $with): array
    {
        $method = $with['method'] ?? 'treaty';
        $type = $with['type'] ?? 'intent';
        // A tender is sealed, so nobody sees the others, and nobody is chosen before it closes.
        $with = [...$with, ...$method === 'tender' ? ['shows' => 'none', 'early' => false, 'late' => false] : [], 'id' => $type === 'serious' || $type !== 'interest' && $with['id']];
        $state = State::ofAddress($home->fullAddress);
        $options = isset($with['options']) ? Options::read((array) $with['options'], $method, (bool) ($state->may_show_best ?? false)) : null;
        $with = $options === null ? $with : [...$with, 'shows' => $options->shows(), 'clock' => in_array('clock', $options->buyers, true), 'ends' => $options->starts === null ? $with['ends'] : CarbonImmutable::now()->addDays(180)];
        $with['terms']['conditions'] = $options === null ? $with['terms']['conditions'] : ($options->isFirm ? [] : array_keys(Round::CONDITIONS));
        // Without a countdown nobody can win time, and the seller chooses when they like.
        $with = $options?->isEndless ? [...$with, 'late' => false, 'early' => true, 'clock' => false] : $with;
        self::refuseIf($state !== null && ! $state->is_open, "Offers are not open in {$state?->state}.", 'home');
        self::refuseIf($with['shows'] === 'best' && ! ($state->may_show_best ?? false), 'In this state buyers cannot see the highest price. Choose another option.', 'shows');

        return [[...$with, 'method' => $method, 'type' => $type], $options];
    }

    /**
     * The first offer of a buyer, or a better one.
     *
     * @param  array{price: int, deposit: int, days: int, conditions: list<string>, words: string|null, fixed?: int|null}  $with  price and fixed deposit in cents
     * @param  list<UploadedFile>  $papers
     * @param  array<string, string|null>|null  $legal  the conveyancer of the buyer
     * @param  array<string, mixed>|null  $details  the full form, checked by Answers
     */
    public function offer(int $roundId, User $buyer, array $with, string $agreed, array $papers = [], ?array $legal = null, ?array $details = null): Offer
    {
        return DB::transaction(function () use ($roundId, $buyer, $with, $agreed, $papers, $legal, $details): Offer {
            $round = Round::query()->lockForUpdate()->findOrFail($roundId);
            $home = $this->home($round);
            self::refuseIf($round->isSoon(), 'Offers are not open yet.');
            self::refuseIf($round->isWatchOnly(), 'You can follow this property. The agent does not take offers here.');
            self::refuseIf(! $round->takesOffers() || ! $home->isOpen, 'Offers are closed.');
            self::refuseIf($this->isHost($buyer, $home), 'You sell this home, so you cannot offer for it.');
            $fixed = $with['fixed'] ?? null;
            unset($with['fixed']);
            self::refuseIf($fixed !== null && $fixed > $with['price'], 'The deposit is more than the price.', 'more.deposit.sum');
            $offer = $round->offers()->with('versions')->where('user_id', $buyer->id)->first();
            self::refuseIf($offer !== null && $offer->status !== 'in' && ! ($offer->status === 'back' && $round->may_return), 'You took your offer back, so you cannot offer again in this round.');
            self::refuseIf(array_diff($with['conditions'], $round->terms['conditions']) !== [], 'The seller does not take this condition.', 'conditions');
            self::refuseIf($round->needs_id && $papers === [] && $offer?->id_files === null, 'Add a photo of your ID.', 'papers');

            self::refuseIf($round->type === 'serious' && blank($legal['firm'] ?? $legal['name'] ?? null) && $offer?->legal === null, 'Add the company of your conveyancer or solicitor.', 'legal.firm');

            if ($offer !== null) {
                $last = $offer->now();
                self::refuseIf(! $round->may_lower && $offer->status === 'in' && $with['price'] < $last->price, 'Your price cannot go down. It was '.Version::money($last->price).'.', 'price');
                self::refuseIf($papers === [] && ($details === null || $details === $offer->details) && $offer->status === 'in' && $fixed === $last->deposit_cents && $with === ['price' => $last->price, 'deposit' => $last->deposit, 'days' => $last->settle_days, 'conditions' => $last->conditions, 'words' => $last->words], 'Nothing has changed yet.', 'price');
            }

            $isNew = $offer === null;
            $round->register($buyer->id);
            $offer?->status === 'back' && $offer->update(['status' => 'in']);
            $offer ??= $round->offers()->create(['user_id' => $buyer->id, 'number' => 1 + (int) $round->offers()->max('number'), 'person' => ['name' => $buyer->name, 'email' => $buyer->email, 'phone' => $buyer->phone], 'agreed' => $agreed, 'flag' => $this->doubt($buyer, $home)]);

            if ($papers !== []) {
                $this->files->drop($offer->id_files ?? []);
                $offer->update(['id_files' => $this->files->store('offers', $papers), 'id_at' => now()]);
            }

            filled($legal['firm'] ?? $legal['name'] ?? null) && $offer->update(['legal' => array_filter($legal ?? [])]);
            // A changed offer is looked at again.
            $offer->update([...($details === null ? [] : ['details' => $details]), ...($isNew || $offer->progress === 'received' ? [] : ['progress' => 'received', 'progress_words' => null])]);
            DB::table('offer_drafts')->where(['round_id' => $round->id, 'user_id' => $buyer->id])->delete();
            $version = $offer->versions()->create(['price' => $with['price'], 'deposit' => $with['deposit'], 'deposit_cents' => $fixed, 'settle_days' => $with['days'], 'conditions' => $with['conditions'], 'words' => $with['words'], 'at' => now()]);
            $offer->load('versions');
            $round->step($isNew ? 'offered' : 'improved', "Buyer {$offer->number}: {$version->inWords()}.", 'buyer', $buyer->id, $offer);
            $this->maybeLater($round, $home);
            $this->maybeStart($round, $home);
            $isNew && $offer->update(['lead_id' => $this->leads->note($home->id, ['name' => $buyer->name, 'email' => $buyer->email, 'phone' => $buyer->phone], $buyer->id, 'offer', $version->inWords(), $agreed, ['contract'], true)]);
            // An offer is a real step of whoever shared the home with this buyer.
            $offer->lead_id === null || $this->trail->step($home->id, 'offered', "lead:{$offer->lead_id}", $buyer);
            $price = Version::money($version->price);
            $this->tellHosts($round, $home, "offer.{$version->id}", $isNew ? "New offer: {$price}" : "Better offer: {$price}", "{$offer->name()}, {$home->fullAddress}", $buyer->id);

            // The others hear the same thing at the same moment, and only what the rules let them see.
            if ($round->tells && $round->method !== 'tender' && ($round->options !== null || $round->shows !== 'none') && $offer->isSeen()) {
                $this->tellBuyers($round, "round.{$round->id}.others", $isNew ? 'Someone else made an offer' : 'An offer got better', $home->address, except: $offer->id, always: "{$version->id}", andWho: true);
            }

            return $offer;
        });
    }

    /** Somebody follows the campaign. Enough of them can start the countdown. */
    public function register(int $roundId, User $buyer): void
    {
        DB::transaction(function () use ($roundId, $buyer): void {
            $round = Round::query()->lockForUpdate()->findOrFail($roundId);
            $home = $this->home($round);

            if ($round->status !== 'open' || $this->isHost($buyer, $home) || ! $round->register($buyer->id)) {
                return;
            }

            $round->step('registered', 'A buyer registered.', 'buyer', $buyer->id);
            $this->maybeStart($round, $home);
        });
    }

    /** @param array<string, mixed> $input */
    public function settings(Round $round, array $input, User $by): void
    {
        $home = $this->home($round);
        array_key_exists('method', $input) && $this->change($round, $home, $input, $by);
        $new = array_values(array_diff(array_map(intval(...), $input['helpers'] ?? $round->helpers), $round->helpers));
        $round->update([
            ...(array_key_exists('helpers', $input) ? ['helpers' => array_values(array_map(intval(...), $input['helpers'] ?? []))] : []), ...(array_key_exists('legal', $input) ? ['legal' => array_filter($input['legal'] ?? []) ?: null] : []), ...(isset($input['tells']) ? ['tells' => (bool) $input['tells']] : []),
            ...(isset($input['options']) && $round->options !== null ? ['options' => [...$round->options, ...array_map(boolval(...), array_intersect_key($input['options'], ['near' => true, 'hour' => true]))]] : []),
        ]);
        array_intersect_key(['helpers' => 1, 'legal' => 1, 'tells' => 1], $input) === [] && array_key_exists('method', $input) || $round->step('settings', 'Changed: '.implode(', ', array_keys(array_intersect_key(['helpers' => 1, 'legal' => 1, 'tells' => 1, 'options' => 1], $input)) === [] ? ['nothing'] : array_values(array_intersect_key(['helpers' => 'the sales team', 'legal' => 'the legal contacts', 'tells' => 'the notifications', 'options' => 'the reminders'], $input))).'.', $this->whoIs($by, $home), $by->id);

        foreach (User::query()->whereKey($new)->get() as $helper) {
            $this->tell($helper, $round, 'helper', 'You look after the offers of a home', "{$home->fullAddress}. {$by->name} chose you. You hear of each offer.", "/offers/{$round->id}");
        }
    }

    /**
     * The rules that buyers read. They can change until the first buyer registers, and then they are the same for everyone.
     *
     * @param  array<string, mixed>  $input
     */
    private function change(Round $round, VisitHome $home, array $input, User $by): void
    {
        DB::transaction(function () use ($round, $home, $input, $by): void {
            $now = Round::query()->lockForUpdate()->findOrFail($round->id);
            self::refuseIf($now->status !== 'open', 'This campaign has ended.', 'method');
            self::refuseIf($now->buyers() > 0, 'A buyer registered in the meantime and read these rules, so they stay as they are.', 'method');
            $before = Rules::of($now, $home->zone);
            // The countdown has its own page, so it stays as it runs.
            $kept = Options::of($now)->toArray();
            $picked = array_intersect_key((array) ($input['options'] ?? []), ['buyers' => 1, 'public' => 1, 'firm' => 1, 'deposit' => 1]);
            [$with, $options] = self::arrange($home, ['method' => $input['method'] ?? $now->method, 'type' => $input['type'] ?? $now->type, 'ends' => $now->ends_at, 'late' => $now->late_minutes > 0, 'early' => $now->may_end_early, 'shows' => $now->shows, 'id' => (bool) ($input['id'] ?? $now->needs_id), 'terms' => ['deposit' => (int) ($input['deposit'] ?? $now->terms['deposit']), 'days' => (int) ($input['days'] ?? $now->terms['days']), 'conditions' => $now->terms['conditions'], 'note' => array_key_exists('note', $input) ? $input['note'] : $now->terms['note']], 'options' => [...$kept, ...$picked]]);
            $now->update(['method' => $with['method'], 'type' => $with['type'], 'options' => [...$now->options ?? [], ...($options?->toArray() ?? [])], 'shows' => $with['shows'], 'has_clock' => $with['clock'], 'needs_id' => $with['id'], 'terms' => $with['terms'], 'late_minutes' => $with['late'] ? $now->late_minutes : 0, 'may_end_early' => $with['early']]);
            $new = array_values(array_diff(Rules::of($now, $home->zone), $before));
            $now->step('settings', 'The rules changed before the first buyer. '.($new === [] ? '' : 'Now: '.implode(' ', $new)), $this->whoIs($by, $home), $by->id);
        });
        $round->refresh();
    }

    /** A little more, with all the same terms. */
    public function raise(Offer $offer, User $buyer, int $cents): Offer
    {
        $last = $offer->now();

        return $this->offer($offer->round_id, $buyer, ['price' => $last->price + $cents, 'deposit' => $last->deposit, 'days' => $last->settle_days, 'conditions' => $last->conditions, 'words' => $last->words, 'fixed' => $last->deposit_cents], $offer->agreed);
    }

    public function takeBack(Offer $offer, User $buyer): void
    {
        DB::transaction(function () use ($offer, $buyer): void {
            $round = Round::query()->lockForUpdate()->findOrFail($offer->round_id);
            $offer->refresh();
            self::refuseIf(! $offer->stands() || in_array($round->status, ['done', 'stopped'], true), 'This offer has ended already.');
            $wasChosen = $offer->status === 'chosen';
            $offer->update(['status' => 'back']);
            DB::table('offer_buyers')->where(['round_id' => $round->id, 'user_id' => $buyer->id])->delete();
            $round->proposed_id === $offer->id && $round->update(['proposed_id' => null]);
            $round->step('back', "Buyer {$offer->number} took the offer back.", 'buyer', $buyer->id, $offer);
            $wasChosen && $this->again($round);
            $home = $this->home($round);
            $this->tellHosts($round, $home, "back.{$offer->id}", 'An offer was taken back', "{$offer->name()}, {$home->fullAddress}", $buyer->id);
        });
    }

    /** The agent says where they are with an offer. The buyer hears it at once. */
    public function progress(Offer $offer, string $to, ?string $words, User $by): void
    {
        DB::transaction(function () use ($offer, $to, $words, $by): void {
            $round = Round::query()->lockForUpdate()->findOrFail($offer->round_id);
            $offer->refresh();
            self::refuseIf($offer->status !== 'in' || in_array($round->status, ['done', 'stopped'], true), 'This offer has ended.');
            self::refuseIf($to === 'incomplete' && blank($words), 'Tell the buyer what is missing.', 'words');
            $offer->update(['progress' => $to, 'progress_words' => $words, ...($to === 'declined' ? ['status' => 'out'] : [])]);
            $round->proposed_id === $offer->id && $to === 'declined' && $round->update(['proposed_id' => null]);
            $round->step('progress', "Buyer {$offer->number}: ".Str::lower(Offer::PROGRESS[$to]).'.', $this->whoIs($by, $this->home($round)), $by->id, $offer);
            $home = $this->home($round);
            [$title, $text] = match ($to) {
                'progressed' => ['Your offer goes on', "{$home->address}. The agent looks at it with the seller."], 'incomplete' => ['Your offer needs something', "{$home->address}: {$words}"],
                'declined' => ['The seller says no to your offer', trim("{$home->address}. {$words}")], default => ['We have your offer', "{$home->address}. The agent has it, and you hear from us."],
            };
            $offer->user === null || $this->tell($offer->user, $round, "progress.{$offer->id}.{$to}.".now()->getTimestamp(), $title, $text, "/offers/{$round->id}");
        });
    }

    /** The countdown waited for offers, and there are enough now. Everyone hears the end at the same moment. */
    private function maybeStart(Round $round, VisitHome $home): void
    {
        $starts = $round->options['starts'] ?? null;
        $count = $starts === null ? 0 : (($starts['who'] ?? 'offers') === 'buyers' ? $round->buyers() : $round->offers()->where('status', 'in')->count());

        if ($starts === null || $count < (int) $starts['offers']) {
            return;
        }

        $end = CarbonImmutable::parse(now($home->zone)->addDays((int) $starts['days'])->format('Y-m-d').' '.$starts['at'], $home->zone)->utc();
        $round->update(['ends_at' => $end, 'first_end' => $end, 'options' => [...(array) $round->options, 'starts' => null]]);
        $words = $end->setTimezone($home->zone)->format('l j F, g:i a');
        $round->step('started', "The countdown started. Offers close {$words}.", 'clock');
        $this->tellBuyers($round, "round.{$round->id}.started", 'The countdown has started', "{$home->address}. Offers close {$words}.", andWho: true);
        $this->tellHosts($round, $home, 'started', 'The countdown has started', "{$home->fullAddress}. Offers close {$words}.");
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
    public function choose(Round $round, Offer $offer, User $by, ?string $how, bool $agrees = false): void
    {
        DB::transaction(function () use ($round, $offer, $by, $how, $agrees): void {
            $round = Round::query()->lockForUpdate()->findOrFail($round->id);
            $offer->refresh();
            $home = $this->home($round);
            $isSeller = $this->owners->sells($by->id, $home->id);
            $this->checkChoice($round, $offer);
            $decides = $this->settings->get('offers.agent-decides') === true;
            self::refuseIf(! $isSeller && ! $decides && $this->sellers($home->id) !== [], 'The seller is on SRE and must say yes here.');
            self::refuseIf(! $isSeller && ! $decides && blank($how), 'Tell how the seller said yes, such as: by email on 3 March.', 'how');
            self::refuseIf(! $isSeller && $decides && ! $agrees && blank($how), 'Tick that the seller agrees.', 'agrees');
            $how = $isSeller ? null : ($how ?? 'the seller agrees');
            $offer->update(['status' => 'chosen']);
            $round->update(['status' => 'agreed', 'chosen_id' => $offer->id, 'chosen_at' => now(), 'chosen_by' => $by->id, 'how' => $isSeller ? null : $how, 'proposed_id' => null]);
            $round->step('chosen', $isSeller ? "The seller says yes to buyer {$offer->number}." : "The seller says yes to buyer {$offer->number}. The agent wrote: {$how}", $isSeller ? 'seller' : 'agent', $by->id, $offer);
            $price = Version::money($offer->now()->price);
            $offer->user === null || $this->tell($offer->user, $round, "chosen.{$offer->id}", 'The seller says yes to your offer', "{$price} for {$home->address}. Next comes the contract.", "/offers/{$round->id}", ["The seller says yes to your offer of {$price} for {$home->address}.", ...($round->legal === null ? [] : ['The conveyancer of the seller: '.implode(', ', array_filter($round->legal)).'.']), 'This is not a contract yet. '.Str::ucfirst($home->host).' sends you the contract. Ask a lawyer or conveyancer to read it before you sign.']);
            $this->tellBuyers($round, "round.{$round->id}.chosen.{$offer->id}", 'The seller chose another offer', "{$home->address}. Your offer stays here in case it does not go ahead. You can take it back.", $offer->id);
            $this->stages->underOffer($home->id, true);
            $this->tellHosts($round, $home, "chosen.{$offer->id}", $isSeller ? "The seller says yes to {$offer->name()}" : "The winner is {$offer->name()}", "{$price}, {$home->fullAddress}. Now send the contract.", $by->id);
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
            self::refuseIf((! $round->waits() && ! $round->isEndless() && $end->lte($round->ends_at)) || $end->isPast(), 'Choose a time after the one it has now.', 'day');
            self::refuseIf($round->pausedFor() !== null && $end->lt(now()->addSeconds((int) $round->pausedFor())), 'Buyers had more time than this when you paused. Choose a later time, or press Resume.', 'day');
            $wasClosed = ! $round->takesOffers();
            $round->update(['ends_at' => $end, 'first_end' => $end, 'told_end_at' => null, 'proposed_id' => null, 'options' => $round->options === null ? null : [...$round->options, 'starts' => null, 'endless' => false, 'paused' => null]]);
            $words = $end->setTimezone($home->zone)->format('l j F, g:i a');
            $round->step($wasClosed ? 'again' : 'later', $wasClosed ? "Everyone may give a last and best offer until {$words}." : "The end moved to {$words}.", $this->whoIs($by, $home), $by->id);
            $this->tellBuyers($round, "round.{$round->id}.end.{$end->getTimestamp()}", $wasClosed ? 'Give your last and best offer' : 'You have more time', "{$home->address}, until {$words}. Everyone got this message at the same time.");
        });
    }

    /** The clock stands still, and goes on later with the same time. Buyers can still offer, and nobody loses a minute. */
    public function pause(Round $round, User $by, bool $isPaused): void
    {
        DB::transaction(function () use ($round, $by, $isPaused): void {
            $round = Round::query()->lockForUpdate()->findOrFail($round->id);
            $home = $this->home($round);
            $left = $round->pausedFor();
            self::refuseIf($round->status !== 'open' || $round->isSoon() || $round->waits(), 'The countdown does not run now.');
            self::refuseIf($isPaused ? $left !== null || $round->isEndless() || $round->ends_at->isPast() : $left === null, $isPaused ? 'There is no countdown to pause.' : 'The countdown is not paused.');
            $end = $isPaused ? now()->toImmutable()->addDays(90) : now()->toImmutable()->addSeconds((int) $left);
            $round->update(['ends_at' => $end, 'first_end' => $end, 'told_end_at' => null, 'options' => [...($round->options ?? Options::of($round)->toArray()), 'endless' => $isPaused, 'paused' => $isPaused ? (int) now()->diffInSeconds($round->ends_at) : null]]);
            $words = $end->setTimezone($home->zone)->format('l j F, g:i a');
            $round->step($isPaused ? 'paused' : 'resumed', $isPaused ? 'The countdown is paused. The time that is left stays.' : "The countdown runs again, until {$words}.", $this->whoIs($by, $home), $by->id);
            $this->tellBuyers($round, "round.{$round->id}.".($isPaused ? 'paused' : 'resumed').'.'.now()->getTimestamp(), $isPaused ? 'The countdown is paused' : 'The countdown runs again', $isPaused ? "{$home->address}. You can still offer, and you lose no time." : "{$home->address}, until {$words}.", andWho: true);
        });
    }

    /** No countdown any more: buyers offer until the seller has chosen. It never takes time from anybody. */
    public function noClock(Round $round, User $by): void
    {
        DB::transaction(function () use ($round, $by): void {
            $round = Round::query()->lockForUpdate()->findOrFail($round->id);
            $home = $this->home($round);
            self::refuseIf($round->status !== 'open' || $round->isSoon() || ($round->isEndless() && $round->pausedFor() === null), 'There is no countdown to end.');
            self::refuseIf($round->method === 'tender', 'A tender closes on its day, so the countdown stays.');
            $end = now()->toImmutable()->addDays(90);
            $round->update(['ends_at' => $end, 'first_end' => $end, 'told_end_at' => null, 'may_end_early' => true, 'options' => [...($round->options ?? Options::of($round)->toArray()), 'starts' => null, 'endless' => true, 'paused' => null]]);
            $round->step('no-clock', 'The countdown ended. Buyers can offer until the seller has chosen.', $this->whoIs($by, $home), $by->id);
            $this->tellBuyers($round, "round.{$round->id}.no-clock.".now()->getTimestamp(), 'No countdown any more', "{$home->address}. You can offer until the seller has chosen, so give a good offer early.", andWho: true);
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

        // A campaign without a countdown goes on until the agent ends it.
        foreach (Round::query()->where('status', 'open')->where('options->endless', true)->where('ends_at', '<', now()->addDays(30))->limit(200)->get() as $round) {
            $round->update(['ends_at' => $end = CarbonImmutable::now()->addDays(90), 'first_end' => $end]);
        }

        foreach (Round::query()->where('status', 'open')->whereNull('told_end_at')->where('ends_at', '<=', now())->orderBy('id')->limit(200)->get() as $round) {
            $home = $this->homes->home($round->listing_id);
            $round->update(['told_end_at' => now()]);
            $count = $round->offers()->where('status', 'in')->count();
            $round->step('ended', $count === 1 ? 'Offers closed, with 1 offer.' : "Offers closed, with {$count} offers.", 'clock');

            if ($home !== null) {
                $end = $round->ends_at->getTimestamp();
                $this->tellHosts($round, $home, "ended.{$end}", $count === 0 ? 'Offers closed, and nobody offered' : "Offers closed: {$count} to choose from", $home->fullAddress);
                $this->tellBuyers($round, "round.{$round->id}.ended.{$end}", ($round->options['after'] ?? false) === true ? 'The countdown is over' : 'Offers are closed', "{$home->address}. ".(($round->options['after'] ?? false) === true ? 'You can still offer until the seller has chosen.' : 'The seller chooses now, and you hear it from us.'), andWho: true);
            }

            $done++;
        }

        // At 70 percent of the time, and one hour before the end. A buyer with an unsent form hears it too.
        foreach (Round::query()->where('status', 'open')->whereBetween('ends_at', [now(), now()->addDays(27)])->whereNotNull('options')->limit(500)->get() as $round) {
            $start = $round->starts_at ?? $round->created_at;
            $isHour = $round->ends_at->lte(now()->addHour());
            $options = Options::of($round);
            $home = ! $options->isEndless && ($isHour ? $options->isHour : $options->isNear) ? $this->homes->home($round->listing_id) : null;

            if ($home === null || (! $isHour && $start->diffInSeconds(now()) < 0.7 * $start->diffInSeconds($round->ends_at))) {
                continue;
            }

            $key = "round.{$round->id}.".($isHour ? 'hour' : 'seventy').".{$round->first_end->getTimestamp()}";
            $title = $isHour ? 'Offers close in an hour' : 'Not much time left for offers';
            $words = "{$home->address}, ".$round->ends_at->setTimezone($home->zone)->format('l j F, g:i a').'.';
            $this->tellBuyers($round, $key, $title, $words);
            User::query()->whereIn('id', DB::table('offer_buyers')->where('round_id', $round->id)->whereNotIn('user_id', $round->offers()->getQuery()->reorder()->whereNotNull('user_id')->select('user_id'))->select('user_id'))->get()->each(fn (User $one) => $this->notifier->tell($one, new Alert(AlertKind::Offer, $key, $title, "{$words} You have not sent your offer yet.", "/offers/{$round->id}")));
        }

        foreach (Round::query()->where('status', 'open')->whereBetween('ends_at', [now(), now()->addDay()])->where('created_at', '<', now()->subDay())->limit(500)->get() as $round) {
            if ($round->isEndless() || $round->waits()) {
                continue;
            }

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
        self::refuseIf(! $round->may_end_early && ($round->ends_at->isFuture() || $round->waits()), 'The rules say that nobody is chosen before it closes.');
        self::refuseIf($offer->status !== 'in', 'This offer has ended.');
        self::refuseIf(! $offer->isSeen(), 'SRE must look at this offer first.');
    }

    private function again(Round $round): void
    {
        $home = $this->home($round);
        $this->stages->underOffer($home->id, false);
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

        if ($round->late_minutes === 0 || $round->ends_at->isPast() || $end->lte($round->ends_at)) {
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

    private function tellBuyers(Round $round, string $key, string $title, string $words, ?int $except = null, string $always = '', bool $andWho = false): void
    {
        $alert = new Alert(AlertKind::Offer, trim("{$key}.{$always}", '.'), $title, $words, "/offers/{$round->id}");

        foreach ($round->offers()->with('user')->where('status', 'in')->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except))->get() as $one) {
            $one->user === null || $this->notifier->tell($one->user, $alert);
        }

        // Who registered and did not offer hears the news of the campaign too.
        if ($andWho) {
            User::query()->whereIn('id', DB::table('offer_buyers')->where('round_id', $round->id)->whereNotIn('user_id', $round->offers()->getQuery()->reorder()->whereNotNull('user_id')->select('user_id'))->select('user_id'))->get()->each(fn (User $one) => $this->notifier->tell($one, $alert));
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
