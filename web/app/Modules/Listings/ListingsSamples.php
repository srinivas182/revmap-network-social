<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Carbon\CarbonImmutable;

/** Homes in every stage, with stock photos, and open times for the coming days. */
final class ListingsSamples implements AddsSamples, ProvidesSamples
{
    private const PLACES = [['Geelong', '3220'], ['Lara', '3212'], ['Ocean Grove', '3226'], ['Torquay', '3228'], ['Leopold', '3224']];

    private const STREETS = ['Sample Street', 'Example Road', 'Test Avenue', 'Demo Drive'];

    private const HEADLINES = ['Light, space and a garden', 'Walk to the river', 'Room for the whole family', 'Close to the beach', 'Quiet street, big yard', 'New kitchen, ready to move in'];

    private const WORDS = ['Morning sun fills the kitchen, two streets from the water.', 'A quiet street near a school, a park and the bus.', 'A garden with fruit trees, a shed with power and room for a trailer.'];

    private const FEATURES = [['Shed', 'Study'], ['Pool', 'Outdoor entertaining'], ['Solar panels', 'Ducted heating'], ['Fenced yard']];

    /** So the page of a home shows every part it can have. */
    private const MORE = [
        ['Air conditioning', 'Built-in wardrobes', 'Dishwasher', 'Remote garage', 'Courtyard', 'Water tank'], ['Ducted heating', 'Alarm system', 'Spa', 'Deck', 'Secure parking', 'Garden shed'],
        ['Solar panels', 'Floorboards', 'Open fireplace', 'Balcony', 'Outdoor entertaining', 'Fully fenced'], ['Ducted cooling', 'Study', 'Gas heating', 'Pool', 'Workshop', 'Side access'],
    ];

    /** "Big Buck Bunny" by the Blender Foundation, free for everyone to show. */
    private const FILM = 'https://www.youtube.com/watch?v=aqz-KE-bpKQ';

    /** A public example of Matterport, a building site. It only shows how the part works. */
    private const TOUR = 'https://my.matterport.com/show/?m=SxQL3iGyoDo';

    public function __construct(private readonly Listings $listings, private readonly PhotoMaker $photos) {}

    public function order(): int
    {
        return 30;
    }

    public function samples(Cast $cast): void
    {
        $sale = [...array_fill(0, 22, 'active'), 'coming_soon', 'coming_soon', 'under_offer', 'under_offer', ...array_fill(0, 8, 'sold'), 'draft', 'draft'];

        foreach ($sale as $at => $status) {
            $this->home($cast, $at, Status::from($status), false);
        }

        foreach (['active', 'active', 'active', 'active', 'active', 'active', 'let', 'let'] as $at => $status) {
            $this->home($cast, 100 + $at, Status::from($status), true);
        }
    }

    private function home(Cast $cast, int $at, Status $status, bool $isRental): void
    {
        [$suburb, $postcode] = self::PLACES[$at % 5];
        $isCoast = $isRental || $at % 4 !== 3;
        $agency = $cast->agencies[$isCoast ? 'agency' : 'agency2'];
        $agent = $cast->person($isRental ? 'manager' : ($isCoast ? ['agent', 'agent', 'agent2', 'agency'][$at % 4] : 'agency2'));
        $price = 540_000 + ($at * 73_000) % 910_000;
        $isDraft = $status === Status::Draft;
        $listing = $this->listings->save(new Listing(['agency_id' => $agency, 'agent_id' => $agent->id]), [
            'kind' => 'residential', 'is_rental' => $isRental, 'category' => ['House', 'House', 'Townhouse', 'Unit'][$at % 4], 'status' => $status,
            'street_number' => $number = (string) (3 + $at * 2), 'street' => $street = self::STREETS[$at % 4], 'suburb' => $suburb, 'state' => 'VIC', 'postcode' => $postcode,
            'beds' => 2 + $at % 4, 'baths' => 1 + $at % 3, 'cars' => 1 + $at % 2, 'land_m2' => 320 + ($at * 41) % 500,
            'price' => $isRental ? null : ($at % 9 === 4 ? null : $price), 'price_text' => ! $isRental && $at % 9 === 4 ? 'Contact agent' : null, 'rent_week' => $isRental ? 460 + $at % 10 * 35 : null,
            'headline' => self::HEADLINES[$at % 6], 'description' => self::WORDS[$at % 3]."\n\nThis is a made-up home for testing. The photos are stock photos of other homes.", 'features' => self::FEATURES[$at % 4],
            ...$status === Status::Sold ? ['sold_price' => $price + 12_000, 'sold_on' => now()->subDays(5 + $at)->toDateString()] : [],
        ], null, 'sample');
        $listing->forceFill(['published_at' => $isDraft ? null : now()->subDays(1 + $at % 40), 'bonus' => $isRental || $isDraft ? null : 1_500 + $at % 6 * 250])->save();

        $position = 0;

        foreach (SamplePhotos::of($isRental ? $at - 85 : $at) as $part => $picture) {
            $listing->media()->create([...$this->photos->make($listing->id, $picture), 'kind' => 'photo', 'source' => 'sample', 'source_key' => hash('sha256', "{$listing->id}-{$part}"), 'position' => $position++, 'status' => 'ready']);
        }

        $cast->homes[] = ['id' => $listing->id, 'agency' => $agency, 'agent' => $agent->id, 'live' => $status === Status::Active, 'rental' => $isRental, 'number' => $number, 'street' => $street, 'suburb' => $suburb, 'postcode' => $postcode, 'price' => $listing->price];
        $status === Status::Active && $at % 2 === 0 && $this->visits($cast, $listing, $at);
        $this->listings->touched($listing, ['media', 'visits']);
    }

    private function visits(Cast $cast, Listing $listing, int $at): void
    {
        $base = CarbonImmutable::now('Australia/Melbourne')->startOfDay();
        $hour = 10 + $at % 5;

        foreach ([$base->subDays(7), $base->addDay(), $base->next(CarbonImmutable::SATURDAY)->addWeek()] as $day) {
            $starts = $day->setTime($hour, 0)->utc();
            $visit = $listing->visits()->create(['starts_at' => $starts, 'ends_at' => $starts->addMinutes(30)]);
            $cast->visits[] = ['id' => $visit->id, 'home' => $listing->id, 'agency' => (int) $listing->agency_id, 'agent' => (int) $listing->agent_id, 'starts' => $starts->toIso8601String(), 'ends' => $starts->addMinutes(30)->toIso8601String()];
        }
    }

    public function add(): void
    {
        $homes = Listing::query()->where('description', 'like', '%made-up home for testing%')->whereNull('video_url')->orderBy('id')->get();

        foreach ($homes as $home) {
            $home->update(['video_url' => self::FILM, 'features' => array_values(array_unique([...$home->features ?? [], ...self::MORE[$home->id % 4]]))]);
            $key = hash('sha256', "{$home->id}-plan");
            $home->media()->where('source_key', $key)->exists() || $home->media()->create([...$this->photos->make($home->id, PlanDrawing::make((int) $home->beds)), 'kind' => 'floorplan', 'source' => 'sample', 'source_key' => $key, 'position' => 50, 'status' => 'ready']);
            $this->listings->touched($home, ['media', 'features']);
        }

        Listing::query()->where('description', 'like', '%made-up home for testing%')->whereNull('tour_url')->update(['tour_url' => self::TOUR]);
    }
}
