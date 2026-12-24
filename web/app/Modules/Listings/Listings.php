<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Listings\Contracts\IncomingListing;
use App\Modules\Listings\Contracts\ListingIntake;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Events\EventRecorder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Every change to a listing goes through here, so rules, history and events are never missed. */
final class Listings implements ListingIntake
{
    /** Kept by SRE. A CRM can never set these. */
    private const OURS = ['package', 'bonus', 'agency_id', 'created_by', 'published_at'];

    /** Not worth a line in the history. */
    private const QUIET = ['updated_at', 'created_at', 'source_modified_at', 'source_hash', 'id'];

    public function __construct(private readonly EventRecorder $events, private readonly AgencyDirectory $directory) {}

    /** @param array<string, mixed> $fields */
    public function save(Listing $listing, array $fields, ?User $by, string $source = 'person'): Listing
    {
        return DB::transaction(function () use ($listing, $fields, $by, $source): Listing {
            $isNew = ! $listing->exists;
            $listing->fill($fields);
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

        if (in_array($to->value, Status::live(), true) && ($missing = $listing->missing()) !== []) {
            throw ValidationException::withMessages(['status' => 'Still needed: '.implode('; ', $missing).'.']);
        }

        $this->save($listing, [...$with, 'status' => $to, 'published_at' => $listing->published_at ?? ($to === Status::Draft ? null : now())], $by);
    }

    public function receive(IncomingListing $incoming): array
    {
        return DB::transaction(function () use ($incoming): array {
            $listing = Listing::query()->where(['agency_id' => $incoming->agencyId, 'external_id' => $incoming->externalId])->lockForUpdate()->first();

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
            $listing ??= new Listing(['agency_id' => $incoming->agencyId, 'external_id' => $incoming->externalId]);
            $fields = array_diff_key($incoming->fields, array_flip(self::OURS));
            $status = isset($fields['status']) ? Status::from($fields['status']) : ($isNew ? ($incoming->hold ? Status::Draft : Status::Active) : null);

            // "Current" in the CRM does not end an Early Access or Coming soon started here.
            if ($status === Status::Active && in_array($listing->status, [Status::EarlyAccess, Status::ComingSoon], true) && ! $isNew) {
                $status = null;
            }

            $fields = array_diff_key($fields, ['status' => 1]);

            if ($status !== null) {
                $fields['status'] = $status;
                $fields['published_at'] = $listing->published_at ?? ($status === Status::Draft ? null : now());
            }

            if (isset($fields['crm_agent']['email'])) {
                $fields['agent_id'] = $this->directory->agentByEmail($incoming->agencyId, $fields['crm_agent']['email']) ?? $fields['agent_id'] ?? $listing->agent_id;
            }

            $this->save($listing, [...$fields, 'notes' => $incoming->notes, 'source_hash' => $incoming->hash, 'source_modified_at' => $incoming->modifiedAt], null, 'crm');

            if ($incoming->media !== null) {
                $this->syncMedia($listing, $incoming->media);
            }

            if ($incoming->visits !== null) {
                $this->syncVisits($listing, $incoming->visits);
            }

            if ($incoming->media !== null || $incoming->visits !== null) {
                $this->touched($listing, ['photos', 'visits']);
            }

            return ['result' => $isNew ? 'new' : 'changed', 'id' => $listing->id];
        });
    }

    public function correct(int $agencyId, array $externalIds, array $fields, ?string $note, User $by): int
    {
        return DB::transaction(function () use ($agencyId, $externalIds, $fields, $note, $by): int {
            $homes = Listing::query()->where('agency_id', $agencyId)->whereIn('external_id', $externalIds)->lockForUpdate()->get();

            foreach ($homes as $home) {
                $change = [...$fields, 'notes' => array_values(array_diff($home->notes, [$note]))];

                if (isset($change['status'])) {
                    $change['status'] = Status::from($change['status']);
                    $change['published_at'] = $home->published_at ?? now();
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

    /** @param list<array{0: string, 1: string}> $visits */
    private function syncVisits(Listing $listing, array $visits): void
    {
        Visit::query()->where('listing_id', $listing->id)->where('starts_at', '>', now())->delete();
        $rows = array_map(fn (array $one): array => ['listing_id' => $listing->id, 'starts_at' => $one[0], 'ends_at' => $one[1]], $visits);
        Visit::query()->upsert($rows, ['listing_id', 'starts_at'], ['ends_at']);
    }
}
