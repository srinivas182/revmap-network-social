<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Models\User;
use App\Modules\Inspections\Contracts\Met;
use App\Modules\Leads\Contracts\LeadFacts;
use App\Modules\Listings\Contracts\PublicHome;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\People\Contracts\PublicPeople;
use App\Modules\Sellers\Contracts\HomeOwners;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Who dealt with whom. Everyone who sold, bought or rented is asked, so an agent cannot ask only the happy ones. */
final readonly class Proofs
{
    public function __construct(private PublicHomes $homes, private HomeOwners $owners, private LeadFacts $leads, private Met $met, private AgencyDirectory $directory, private PublicPeople $people, private Settings $settings) {}

    /** A home was sold or let: its seller and its buyer hear from us some days later. */
    public function ended(int $listingId): void
    {
        $home = $this->homes->find($listingId);

        if ($home === null || $home->agentId === null || $home->ownerId !== null || ! in_array($home->market, ['sold', 'let'], true)) {
            return;
        }

        foreach ($this->owners->of($listingId) as $owner) {
            $this->keep($home->agentId, $owner, $home->market === 'sold' ? How::Sold : How::Let, $home->id, now(), true);
        }

        foreach ($this->leads->buyers($listingId) as $buyer) {
            $this->keep($home->agentId, $buyer, $home->market === 'sold' ? How::Bought : How::Rented, $home->id, now(), true);
        }
    }

    /** Who met an agent at a home. They can write, and we send no email about it. */
    public function between(User $person, int $agentId): ?Ask
    {
        foreach ($this->met->by($person->id, now()->subMonths($this->months())) as $one) {
            $one['agent'] === $agentId && $this->keep($agentId, $person->id, How::Visited, $one['home'], $one['at'], false);
        }

        return $this->mine($person)->where('agent_id', $agentId)->first();
    }

    /** @return Builder<Ask> agents this person may write about */
    public function mine(User $person): Builder
    {
        return Ask::query()->with(['agent', 'review'])->where('person_id', $person->id)->where(fn ($some) => $some->where('happened_at', '>', now()->subMonths($this->months()))->orWhereHas('review'))->latest('happened_at');
    }

    /** Everyone this person met lately, before we show the list. */
    public function gather(User $person): void
    {
        foreach ($this->met->by($person->id, now()->subMonths($this->months())) as $one) {
            $this->keep($one['agent'], $person->id, How::Visited, $one['home'], $one['at'], false);
        }
    }

    /** The agent asks a client from before SRE, about a home that they sold or let here. */
    public function invite(User $agent, PublicHome $home, string $name, string $email, bool $isOwner): Ask
    {
        $email = Str::lower($email);
        $member = User::query()->whereRaw('lower(email) = ?', [$email])->first();
        $team = array_merge([], ...array_map(fn (int $agency): array => array_keys($this->directory->everyone($agency)), $this->directory->of($agent->id)));
        $domain = Str::after($email, '@');
        $wrong = match (true) {
            $email === Str::lower($agent->email) => 'You cannot review yourself.',
            $member !== null && in_array($member->id, $team, true), $domain === Str::after(Str::lower($agent->email), '@') && ! in_array($domain, ['gmail.com', 'outlook.com', 'hotmail.com', 'icloud.com', 'yahoo.com', 'bigpond.com', 'live.com', 'me.com', 'yahoo.com.au', 'optusnet.com.au', 'example.com'], true) => 'People of your own agency cannot write about you.',
            Ask::query()->where('agent_id', $agent->id)->where(fn ($some) => $some->where('email', $email)->when($member !== null, fn ($more) => $more->orWhere('person_id', $member?->id)))->whereNotNull('sent_at')->exists() => 'We asked this person already.',
            Ask::query()->where('invited_by', $agent->id)->where('created_at', '>', now()->subDay())->count() >= (int) $this->settings->get('reviews.invites') => 'That is the most for one day. Go on tomorrow.',
            default => null,
        };
        $wrong === null || throw ValidationException::withMessages(['email' => $wrong]);
        $how = $home->market === 'let' ? ($isOwner ? How::Let : How::Rented) : ($isOwner ? How::Sold : How::Bought);
        $ask = Ask::query()->where('agent_id', $agent->id)->where(fn ($some) => $some->where('email', $email)->when($member !== null, fn ($more) => $more->orWhere('person_id', $member?->id)))->first() ?? new Ask(['agent_id' => $agent->id, 'token' => Str::random(40), 'happened_at' => now()]);
        $ask->fill(['person_id' => $member?->id, 'email' => $email, 'name' => $name, 'listing_id' => $home->id, 'how' => $how, 'invited_by' => $agent->id, 'send_on' => today()])->save();

        return $ask;
    }

    private function keep(int $agentId, int $personId, How $how, int $listingId, CarbonImmutable $at, bool $mayWrite): void
    {
        if ($agentId === $personId || ! isset($this->people->agents([$agentId])[$agentId]) || array_intersect($this->directory->of($agentId), $this->directory->of($personId)) !== []) {
            return;
        }

        $ask = Ask::query()->firstOrNew(['agent_id' => $agentId, 'person_id' => $personId], ['token' => Str::random(40), 'how' => $how, 'happened_at' => $at]);
        $isStronger = ! $ask->exists || $how->weight() > $ask->how->weight();

        if (! $isStronger) {
            return;
        }

        $ask->fill(['how' => $how, 'listing_id' => $listingId, 'happened_at' => $at]);
        $mayWrite && $ask->stopped_at === null && $ask->fill(['send_on' => today()->addDays((int) $this->settings->get('reviews.after-days')), 'sent_at' => null, 'reminded_at' => null]);
        $ask->save();
    }

    private function months(): int
    {
        return (int) $this->settings->get('reviews.months');
    }
}
