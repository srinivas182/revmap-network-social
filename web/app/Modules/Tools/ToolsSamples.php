<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Models\User;
use App\Modules\Search\Contracts\SharedFolders;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;

/** Three homes that the buyer looked at, so comparing has something to show. */
final readonly class ToolsSamples implements AddsSamples, ProvidesSamples
{
    private const SEEN = [
        [['noise' => 'good', 'parking' => 'okay', 'roof' => 'good', 'garden' => 'good', 'kitchen' => 'good', 'living' => 'good', 'bathrooms' => 'okay', 'cracks' => 'good', 'damp' => 'good', 'light' => 'good', 'home' => 'good'], 5, 'yes', 'right', 'Sun in the kitchen at ten. Ask what stays.'],
        [['noise' => 'bad', 'parking' => 'good', 'roof' => 'okay', 'kitchen' => 'okay', 'living' => 'good', 'bathrooms' => 'bad', 'cracks' => 'bad', 'damp' => 'okay', 'light' => 'okay', 'home' => 'okay'], 3, 'maybe', 'high', 'Trucks go past. Crack above the bathroom door.'],
        [['noise' => 'good', 'parking' => 'good', 'walls' => 'okay', 'kitchen' => 'bad', 'bedrooms' => 'good', 'storage' => 'good', 'floors' => 'good', 'power' => 'okay', 'light' => 'good', 'home' => 'okay'], 4, 'maybe', 'low', 'Needs a kitchen, but the rooms are big.'],
    ];

    public function __construct(private SharedFolders $folders) {}

    public function order(): int
    {
        return 96;
    }

    public function samples(Cast $cast): void
    {
        $this->add();
    }

    public function add(): void
    {
        $buyer = User::query()->where('email', 'buyer'.Cast::DOMAIN)->first();

        if ($buyer === null || HomeCheck::query()->where('user_id', $buyer->id)->exists()) {
            return;
        }

        foreach (array_slice($this->folders->forSale(3), 0, 3) as $at => $id) {
            [$marks, $stars, $verdict, $price, $words] = self::SEEN[$at];
            HomeCheck::query()->create(['user_id' => $buyer->id, 'listing_id' => $id, 'items' => array_map(fn (string $mark): array => ['mark' => $mark], $marks), 'stars' => $stars, 'verdict' => $verdict, 'price' => $price, 'words' => $words, 'version' => 1]);
            $this->folders->keep($buyer, $id);
        }
    }
}
