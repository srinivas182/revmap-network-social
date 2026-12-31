<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Billing\Contracts\Packages;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\Listings\Contracts\IncomingListing;
use App\Modules\Listings\Contracts\ListingIntake;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\Subscriptions\Contracts\Subscribers;
use App\Platform\Events\EventRecorder;
use App\Platform\Support\HomeTime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Every change to a listing goes through here, so rules, history and events are never missed. */
final class Listings implements ListingIntake
{
    /** Kept by SRE. A CRM can never set these. */
    private const OURS = ['package', 'bonus', 'agency_id', 'created_by', 'published_at', 'by_owner', 'pay_by'];

    /** Not worth a line in the history. */
    private const QUIET = ['updated_at', 'created_at', 'source_modified_at', 'source_hash', 'source', 'crm_status', 'id'];

    /** Written both ways by different CRMs. */
    public const STREETS = ['rd' => 'road', 'st' => 'street', 'ave' => 'avenue', 'av' => 'avenue', 'dr' => 'drive', 'drv' => 'drive', 'ct' => 'court', 'crt' => 'court', 'pl' => 'place', 'cres' => 'crescent', 'cr' => 'crescent', 'cl' => 'close', 'tce' => 'terrace', 'ter' => 'terrace', 'pde' => 'parade', 'hwy' => 'highway', 'bvd' => 'boulevard', 'blvd' => 'boulevard', 'cct' => 'circuit', 'gr' => 'grove', 'gve' => 'grove', 'ln' => 'lane', 'wy' => 'way', 'esp' => 'esplanade', 'sq' => 'square'];

    public function __construct(private readonly EventRecorder $events, private readonly AgencyDirectory $directory, private readonly Packages $packages) {}

    /** @param array<string, mixed> $fields */
    public function save(Listing $listing, array $fields, ?User $by, string $source = 'person'): Listing
    {
        return DB::transaction(function () use ($listing, $fields, $by, $source): Listing {
            $isNew = ! $listing->exists;
            $listing->fill($fields);
            $listing->street = self::streetOnly($listing->street, $listing->suburb);
            $changes = [];

            foreach (array_diff(array_keys($listing->getDirty()), self::QUIET) as $field) {
                $changes[$field] = [$isNew ? null : $listing->getRawOriginal($field), $listing->getAttributes()[$field]];
            }

            $listing->save();

            if ($changes !== []) {
                $kind = $isNew ? 'created' : (isset($changes['status']) ? 'status' : 'changed');
                $listing->events()->create(['user_id' => $by?->id, 'source' => $source, 'kind' => $kind, 'changes' => $changes]);
                $this->events->record(new ListingChanged($listing->id, $listing->agency_id, $listing->status->value, array_keys($changes)));
            }

            return $listing;
        });
    }

    /** Some CRMs and people write the suburb behind the street too: "Sample Road Lara". Then the address would say Lara twice. */
    public static function streetOnly(?string $street, ?string $suburb): ?string
    {
        $end = '/[\s,]+'.preg_quote(trim((string) $suburb), '/').'[\s,]*$/iu';

        if ($street === null || trim((string) $suburb) === '' || preg_match($end, $street) !== 1) {
            return $street;
        }

        $short = trim((string) preg_replace($end, '', $street), " ,\t");
        $last = Str::lower(rtrim(Str::afterLast($short, ' '), '.'));

        // "Old Torquay" in Torquay is a name, "Old Torquay Road Torquay" is not.
        return str_contains($short, ' ') && (isset(self::STREETS[$last]) || in_array($last, [...self::STREETS, 'track', 'rise', 'mews', 'walk', 'view', 'loop', 'link', 'quay', 'row', 'crest'], true)) ? $short : $street;
    }

    /**
     * Photos and open times live beside the listing, so the listing itself does not change with them.
     *
     * @param  list<string>  $what
     */
    public function touched(Listing $listing, array $what): void
    {
        $this->events->record(new ListingChanged($listing->id, $listing->agency_id, $listing->status->value, $what));
    }

    /** @param array<string, mixed> $with such as the sold price */
    public function move(Listing $listing, Status $to, ?User $by, array $with = []): void
    {
        if (! in_array($to, $listing->status->next($listing->is_rental), true)) {
            throw ValidationException::withMessages(['status' => "A listing cannot go from {$listing->status->label()} to {$to->label()}."]);
        }

        if (in_array($to->value, Status::live(), true) && ! in_array($listing->status->value, Status::live(), true) && ($missing = $listing->missing()) !== []) {
            throw ValidationException::withMessages(['status' => 'Still needed: '.implode('; ', $missing).'.']);
        }

        if ($by !== null && ! $listing->by_owner && in_array($to->value, Status::live(), true) && ! in_array($listing->status->value, Status::live(), true) && ! app(Subscribers::class)->mayPublish($listing->agent_id ?? $by->id, $listing->agency_id)) {
            throw ValidationException::withMessages(['status' => 'Your free days are over. Open Subscription in the menu and choose monthly or yearly.']);
        }

        if (in_array($to->value, Status::live(), true) && $this->needsPackage($listing)) {
            throw ValidationException::withMessages(['status' => 'Choose a package first.']);
        }

        $isAgain = $listing->status === Status::Let;
        $this->save($listing, [...$with, ...($isAgain ? ['package' => null] : []), 'status' => $to, 'published_at' => $listing->published_at ?? ($to === Status::Draft ? null : now())], $by);
    }

    /** Nobody sees a home before its package is paid. One that is already on the site stays there. */
    public function needsPackage(Listing $listing): bool
    {
        // A home that is live has one already, and a home that is sold or let is finished.
        return $listing->package === null && ! in_array($listing->status->value, [...Status::live(), Status::Sold->value, Status::Let->value], true) && $this->packages->needed($listing->agency_id, $listing->is_rental, $listing->kind->value);
    }

    public function publish(Listing $listing, string $package, bool $early, ?User $by): void
    {
        $theirs = Status::tryFrom((string) $listing->crm_status);
        $to = match (true) {
            ! in_array($listing->status, [Status::Draft, Status::OffMarket, Status::Withdrawn], true) => $listing->status, $early => Status::EarlyAccess, $theirs !== null && in_array($theirs->value, Status::live(), true) => $theirs, default => Status::Active,
        };
        $this->save($listing, ['package' => $package, 'pay_by' => null, 'status' => $to, 'published_at' => $listing->published_at ?? now()], $by);
    }

    public function receive(IncomingListing $incoming): array
    {
        return DB::transaction(function () use ($incoming): array {
            // Two CRMs of one agency can send the same new home in the same second.
            DB::select('select pg_advisory_xact_lock(?, ?)', [4_004, $incoming->agencyId]);
            $listing = $this->known($incoming) ?? $this->sameHome($incoming);

            if ($listing !== null && ! $this->mayTake($listing, $incoming)) {
                return ['result' => 'twin', 'id' => $listing->id];
            }

            $media = $incoming->media;

            if ($listing !== null && ($listing->external_id === null || $listing->source !== $incoming->source)) {
                // This link looks after the home from now on. What another CRM said about time no longer counts.
                $listing->fill(['external_id' => $this->freeNumber($incoming, $listing), 'source' => $incoming->source, 'source_modified_at' => null, 'source_hash' => null]);
                // Photos that are here stay, unless the new CRM has its own.
                $media = $media === [] ? null : $media;
            }

            if ($listing === null && ! isset($incoming->fields['kind'])) {
                return ['result' => 'unknown', 'id' => null];
            }

            if ($listing?->source_modified_at !== null && $incoming->modifiedAt->lt($listing->source_modified_at)) {
                return ['result' => 'older', 'id' => $listing->id];
            }

            if ($listing?->source_hash === $incoming->hash) {
                // Remember the newest time, so an older file cannot slip in later.
                Listing::query()->whereKey($listing->id)->toBase()->update(['source_modified_at' => $incoming->modifiedAt]);

                return ['result' => 'same', 'id' => $listing->id];
            }

            $isNew = $listing === null;
            $listing ??= new Listing(['agency_id' => $incoming->agencyId, 'external_id' => $this->freeNumber($incoming), 'source' => $incoming->source]);
            $fields = array_diff_key($incoming->fields, array_flip(self::OURS));
            $status = isset($fields['status']) ? Status::from($fields['status']) : ($isNew ? ($incoming->hold ? Status::Draft : Status::Active) : null);

            // "Current" in the CRM does not end an Early Access or Coming soon started here.
            if ($status === Status::Active && in_array($listing->status, [Status::EarlyAccess, Status::ComingSoon], true) && ! $isNew) {
                $status = null;
            }

            if ($status !== null) {
                $listing->crm_status = $status->value;
                $listing->fill(array_intersect_key($fields, ['kind' => 1, 'is_rental' => 1]));

                // The CRM says it is on the market. Here it waits as a draft until someone chooses a package.
                // A home that was let is new again, and needs a new package.
                $isAgain = ! $isNew && $listing->status === Status::Let && in_array($status->value, Status::live(), true);
                $isAgain && $listing->fill(['package' => null, 'status' => Status::Draft]);

                if (in_array($status->value, Status::live(), true) && $this->needsPackage($listing)) {
                    // One that was taken off waits as a draft too, so the agency sees it under Choose a package.
                    $status = $isNew || $isAgain || in_array($listing->status, [Status::OffMarket, Status::Withdrawn], true) ? Status::Draft : null;
                }
            }

            $fields = array_diff_key($fields, ['status' => 1]);

            if ($status !== null) {
                $fields['status'] = $status;
                $fields['published_at'] = $listing->published_at ?? ($status === Status::Draft ? null : now());
            }

            if (isset($fields['crm_agent']['email'])) {
                $fields['agent_id'] = $this->directory->agentByEmail($incoming->agencyId, $fields['crm_agent']['email']) ?? $fields['agent_id'] ?? $listing->agent_id;
            }

            $guide = $fields['guide_url'] ?? null;
            $others = $fields['with_emails'] ?? null;
            unset($fields['guide_url'], $fields['with_emails']);

            // A CRM that names one agent says nothing about the colleague that someone chose here.
            if (is_array($others) && $others !== []) {
                $fields['with_agents'] = array_values(array_unique(array_diff(array_filter(array_map(fn (string $email): ?int => $this->directory->agentByEmail($incoming->agencyId, $email), $others)), [$fields['agent_id'] ?? $listing->agent_id])));
            }

            $this->save($listing, [...$fields, 'notes' => $incoming->notes, 'source_hash' => $incoming->hash, 'source_modified_at' => $incoming->modifiedAt], null, 'crm');

            is_string($guide) && ($listing->guide['source'] ?? null) !== $guide && FetchGuide::dispatch($listing->id, $guide)->afterCommit();

            if ($media !== null) {
                $this->syncMedia($listing, $media);
            }

            if ($incoming->visits !== null) {
                $this->syncVisits($listing, $incoming->visits);
            }

            if ($media !== null || $incoming->visits !== null) {
                $this->touched($listing, ['photos', 'visits']);
            }

            return ['result' => $isNew ? 'new' : 'changed', 'id' => $listing->id];
        });
    }

    public function keepGuide(Listing $listing, string $bytes, string $name, FileStore $files, ?User $by, ?string $source = null): void
    {
        $old = $listing->guide;
        $path = "listings/{$listing->id}/guide-".substr(hash('sha256', $bytes), 0, 24).'.pdf';
        $place = $files->put($path, $bytes, 'application/pdf');
        $this->save($listing, ['guide' => array_filter(['place' => $place, 'path' => $path, 'name' => $name, 'on' => today('Australia/Melbourne')->toDateString(), 'source' => $source])], $by, $by === null ? 'crm' : 'person');
        $old === null || $old['path'] === $path || $files->delete($old['place'], $old['path']);
    }

    /** The CRM's own number, without the mark we add when two CRMs use the same one. */
    public static function theirNumber(Listing $listing): string
    {
        return Str::before((string) $listing->external_id, "~{$listing->source}");
    }

    private static function marked(string $number, ?string $source): string
    {
        return mb_substr($number, 0, 99 - mb_strlen((string) $source)).'~'.$source;
    }

    private function known(IncomingListing $incoming): ?Listing
    {
        $found = Listing::query()->where('agency_id', $incoming->agencyId)->whereIn('external_id', [$incoming->externalId, self::marked($incoming->externalId, $incoming->source)])->lockForUpdate()->get();

        return $found->first(fn (Listing $one): bool => $one->source === $incoming->source) ?? $found->first(fn (Listing $one): bool => $one->source === null || $incoming->source === null);
    }

    /** A home typed in by hand, or sent by another CRM, at the same address. */
    private function sameHome(IncomingListing $incoming): ?Listing
    {
        $want = $incoming->fields;

        if ($incoming->source === null || ! isset($want['street'], $want['suburb'], $want['street_number'])) {
            return null;
        }

        return Listing::query()->where('agency_id', $incoming->agencyId)->where('is_rental', $want['is_rental'] ?? false)->whereRaw('lower(suburb) = ?', [Str::lower($want['suburb'])])
            ->whereIn('status', [Status::Draft->value, ...Status::live()])->where(fn ($query) => $query->whereNull('external_id')->orWhere('source', '!=', $incoming->source))->orderBy('id')->lockForUpdate()->get()
            ->first(fn (Listing $one): bool => self::place($one->only(['unit', 'street_number', 'street'])) === self::place($want));
    }

    /** @param array<string, mixed> $address */
    public static function place(array $address): string
    {
        $words = preg_split('/[^a-z0-9]+/', Str::lower((string) ($address['street'] ?? '')), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        $last = array_pop($words);

        return implode(' ', [preg_replace('/^(unit|apartment|apt|u)\s*|[^a-z0-9]/', '', Str::lower((string) ($address['unit'] ?? ''))), preg_replace('/[^a-z0-9]/', '', Str::lower((string) ($address['street_number'] ?? ''))), ...$words, self::STREETS[$last] ?? $last]);
    }

    private function mayTake(Listing $listing, IncomingListing $incoming): bool
    {
        if ($listing->external_id !== null && $listing->source === $incoming->source) {
            return true;
        }

        return ! in_array($listing->source, $incoming->running, true) && ($incoming->onlyAgent === null || in_array($listing->agent_id, [null, $incoming->onlyAgent], true));
    }

    private function freeNumber(IncomingListing $incoming, ?Listing $except = null): string
    {
        $taken = Listing::query()->where(['agency_id' => $incoming->agencyId, 'external_id' => $incoming->externalId])->when($except?->id, fn ($query, int $id) => $query->whereKeyNot($id))->exists();

        return $taken ? self::marked($incoming->externalId, $incoming->source) : $incoming->externalId;
    }

    public function correct(int $agencyId, array $externalIds, array $fields, ?string $note, User $by, ?string $source = null): int
    {
        return DB::transaction(function () use ($agencyId, $externalIds, $fields, $note, $by, $source): int {
            $numbers = [...$externalIds, ...array_map(fn (string $id): string => self::marked($id, $source), $externalIds)];
            $homes = Listing::query()->where('agency_id', $agencyId)->whereIn('external_id', $numbers)->when($source !== null, fn ($query) => $query->where('source', $source))->lockForUpdate()->get();

            foreach ($homes as $home) {
                $change = [...$fields, 'notes' => array_values(array_diff($home->notes, [$note]))];

                if (isset($change['status'])) {
                    $change['status'] = Status::from($change['status']);
                    $change['crm_status'] = $change['status']->value;

                    if (in_array($change['status']->value, Status::live(), true) && $this->needsPackage($home)) {
                        unset($change['status']);
                    } else {
                        $change['published_at'] = $home->published_at ?? now();
                    }
                }

                $this->save($home, $change, $by);
            }

            return $homes->count();
        });
    }

    /**
     * Keeps the CRM's photos and order. A photo we already hold is not fetched again.
     *
     * @param  list<array{kind: string, url: string, version: string}>  $wanted
     */
    private function syncMedia(Listing $listing, array $wanted): void
    {
        $held = Media::query()->where('listing_id', $listing->id)->get()->keyBy('source_key');
        $keep = [];

        foreach ($wanted as $position => $one) {
            $key = hash('sha256', $one['kind'].'|'.$one['url'].'|'.$one['version']);

            if (isset($keep[$key])) {
                continue;
            }

            $keep[$key] = true;
            $media = $held->get($key);

            if ($media !== null) {
                $media->position === $position || $media->update(['position' => $position]);

                continue;
            }

            $media = $listing->media()->create(['kind' => $one['kind'], 'source' => $one['url'], 'source_key' => $key, 'position' => $position]);
            MakePhoto::dispatch($media->id)->afterCommit();
        }

        foreach ($held as $key => $media) {
            isset($keep[$key]) || RemovePhoto::dispatch($media->id)->afterCommit();
        }
    }

    /**
     * A time keeps its number when the CRM moves it, so the people who booked it can be told.
     *
     * @param  list<array{0: string, 1: string}>  $visits
     */
    private function syncVisits(Listing $listing, array $visits): void
    {
        $zone = HomeTime::zone($listing->state);
        $day = fn (CarbonImmutable $at): string => $at->setTimezone($zone)->toDateString();
        $wanted = collect($visits)->map(fn (array $one): array => [CarbonImmutable::parse($one[0]), CarbonImmutable::parse($one[1])])->keyBy(fn (array $one): int => $one[0]->getTimestamp())->sortKeys();
        $held = Visit::query()->where('listing_id', $listing->id)->orderBy('starts_at')->get();
        $left = $held->filter(function (Visit $one) use ($wanted): bool {
            $same = $wanted->pull($one->starts_at->getTimestamp());
            $same === null || $one->ends_at->equalTo($same[1]) || $one->update(['ends_at' => $same[1]]);

            return $same === null && $one->starts_at->isFuture();
        });
        $moves = [];

        foreach ($left as $one) {
            // Another hour on the same day is the same open home. Another day is a new one, unless it is the only change.
            $key = $wanted->keys()->first(fn (int $key): bool => $day($wanted[$key][0]) === $day($one->starts_at)) ?? ($left->count() === 1 && $wanted->count() === 1 ? $wanted->keys()->first() : null);
            $new = $key === null ? null : $wanted->pull($key);
            $new === null ? $one->delete() : $moves[] = [$one, $new];
        }

        // Two times may swap places, so none is saved while another still holds its place.
        foreach ($moves as [$one, $new]) {
            Visit::query()->where(['listing_id' => $listing->id, 'starts_at' => $new[0]])->whereKeyNot($one->id)->exists() ? $one->delete() : $one->update(['starts_at' => $new[0], 'ends_at' => $new[1]]);
        }

        foreach ($wanted as $new) {
            Visit::query()->updateOrCreate(['listing_id' => $listing->id, 'starts_at' => $new[0]], ['ends_at' => $new[1]]);
        }
    }
}
