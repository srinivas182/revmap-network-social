<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** A new draft with the facts, the words and the photos of a home that was let. The old listing stays as it was. */
final readonly class NewFromOld
{
    /** Never the package, the bonus, the invoices, the dates or the people. */
    private const TAKES = ['kind', 'is_rental', 'category', 'unit', 'street_number', 'street', 'suburb', 'state', 'postcode', 'show_address', 'price', 'price_text', 'show_price', 'show_costs', 'rent_week', 'bond', 'beds', 'baths', 'cars', 'land_m2', 'building_m2', 'rooms', 'headline', 'description', 'features', 'video_url', 'tour_url', 'terms'];

    public function __construct(private Listings $listings) {}

    public function make(Listing $old, User $by): Listing
    {
        return DB::transaction(function () use ($old, $by): Listing {
            $facts = $old->only(self::TAKES);
            $new = $this->listings->save(new Listing(['agency_id' => $old->agency_id, 'agent_id' => $old->agent_id ?? $by->id, 'created_by' => $by->id, 'with_agents' => $old->with_agents]), $facts, $by);

            foreach ($old->media()->where('status', 'ready')->orderBy('position')->get() as $one) {
                $photo = Media::query()->create(['listing_id' => $new->id, 'kind' => $one->kind, 'source' => "copy:{$one->place}:{$one->path}-l.webp", 'source_key' => "copy:{$one->id}", 'position' => $one->position, 'caption' => $one->caption, 'room' => $one->room, 'by_ai' => $one->by_ai]);
                MakePhoto::dispatch($photo->id)->afterCommit();
            }

            return $new;
        });
    }
}
