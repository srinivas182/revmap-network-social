<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Models\User;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\Listings\Contracts\TypedAddress;
use App\Modules\Search\Contracts\SharedFolders;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use App\Platform\Samples\StockPhoto;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Three homes that the buyer looked at, so comparing has something to show. */
final readonly class ToolsSamples implements AddsSamples, ProvidesSamples
{
    private const SEEN = [
        [['noise' => 'good', 'parking' => 'okay', 'roof' => 'good', 'garden' => 'good', 'kitchen' => 'good', 'living' => 'good', 'bathrooms' => 'okay', 'cracks' => 'good', 'damp' => 'good', 'light' => 'good', 'home' => 'good'], 5, 'yes', 'right', 'Sun in the kitchen at ten. Ask what stays.'],
        [['noise' => 'bad', 'parking' => 'good', 'roof' => 'okay', 'kitchen' => 'okay', 'living' => 'good', 'bathrooms' => 'bad', 'cracks' => 'bad', 'damp' => 'okay', 'light' => 'okay', 'home' => 'okay'], 3, 'maybe', 'high', 'Trucks go past. Crack above the bathroom door.'],
        [['noise' => 'good', 'parking' => 'good', 'walls' => 'okay', 'kitchen' => 'bad', 'bedrooms' => 'good', 'storage' => 'good', 'floors' => 'good', 'power' => 'okay', 'light' => 'good', 'home' => 'okay'], 4, 'maybe', 'low', 'Needs a kitchen, but the rooms are big.'],
    ];

    public function __construct(private SharedFolders $folders, private PictureMaker $pictures) {}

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

        if ($buyer === null) {
            return;
        }

        $this->elsewhere($buyer);

        if (HomeCheck::query()->where('user_id', $buyer->id)->whereNotNull('listing_id')->exists()) {
            return;
        }

        foreach (array_slice($this->folders->forSale(3), 0, 3) as $at => $id) {
            [$marks, $stars, $verdict, $price, $words] = self::SEEN[$at];
            HomeCheck::query()->create(['user_id' => $buyer->id, 'listing_id' => $id, 'items' => array_map(fn (string $mark): array => ['mark' => Items::BEFORE[$mark]], $marks), 'stars' => $stars, 'verdict' => $verdict, 'price' => $price, 'words' => $words, 'version' => 1]);
            $this->folders->keep($buyer, $id);
        }
    }

    /** A home that is not on SRE, with a photo of the front as the buyer would take it. */
    private function elsewhere(User $buyer): void
    {
        $address = '14 Example Street, Belmont VIC 3216';
        $plain = TypedAddress::plain($address).' VIC';

        if (SeenHome::query()->where(['user_id' => $buyer->id, 'plain' => $plain])->exists()) {
            return;
        }

        $home = SeenHome::query()->create(['user_id' => $buyer->id, 'folder_id' => $this->folders->choose($buyer, null, 'Weekend inspections'), 'address' => $address, 'plain' => $plain, 'suburb' => 'Belmont', 'state' => 'VIC', 'postcode' => '3216', 'price' => '$780,000 to $840,000', 'beds' => 3, 'baths' => 2, 'cars' => 2, 'land' => 612]);
        $check = HomeCheck::query()->create(['user_id' => $buyer->id, 'seen_id' => $home->id, 'version' => 1, 'verdict' => 'yes', 'items' => ['noise' => ['mark' => 4], 'light' => ['mark' => 5, 'note' => 'Sun in the living room at ten'], 'land' => ['mark' => 4], 'damp' => ['mark' => 2, 'note' => 'Dark marks under the verandah'], 'cracks' => ['mark' => 4], 'trees' => ['mark' => 3], 'parking' => ['mark' => 5], 'privacy' => ['mark' => 3], 'fences' => ['mark' => 4], 'home' => ['mark' => 5], 'kitchen' => ['mark' => 4], 'living' => ['mark' => 5], 'bathrooms' => ['mark' => 3], 'garden' => ['mark' => 5]]]);
        $photo = StockPhoto::home('1570129477492-45c003edd2be');

        if ($photo !== null) {
            Storage::disk('local')->put($path = "home-checks/{$buyer->id}/".Str::random(40), Crypt::encryptString($this->pictures->clean($photo, 1600)));
            $check->photos()->create(['key' => (string) Str::uuid(), 'item' => 'front', 'path' => $path]);
        }
    }
}
