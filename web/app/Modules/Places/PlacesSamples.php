<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Five real suburbs around Geelong, with made-up streets, so search and the map work before the address file is loaded. */
final class PlacesSamples implements ProvidesSamples
{
    private const SUBURBS = ['Geelong' => ['3220', -38.150, 144.360, 9000], 'Lara' => ['3212', -38.022, 144.408, 5000], 'Ocean Grove' => ['3226', -38.262, 144.522, 7000], 'Torquay' => ['3228', -38.332, 144.322, 8000], 'Leopold' => ['3224', -38.190, 144.465, 5000]];

    public function order(): int
    {
        return 40;
    }

    public function samples(Cast $cast): void
    {
        foreach (self::SUBURBS as $name => [$postcode, $lat, $lng, $homes]) {
            DB::table('place_suburbs')->insertOrIgnore(['slug' => Str::slug("{$name} vic {$postcode}"), 'name' => $name, 'state' => 'VIC', 'postcode' => $postcode, 'lat' => $lat, 'lng' => $lng, 'homes' => $homes]);
        }

        foreach ($cast->homes as $at => $home) {
            [, $lat, $lng] = self::SUBURBS[$home['suburb']];
            DB::table('place_addresses')->insertOrIgnore([
                'pid' => 'SAMPLE'.$home['id'], 'number' => $home['number'], 'street' => $home['street'], 'suburb' => $home['suburb'], 'state' => 'VIC', 'postcode' => $home['postcode'],
                'typed' => Str::lower("{$home['number']} {$home['street']} {$home['suburb']} {$home['postcode']}"), 'lat' => $lat + (($at * 37) % 19 - 9) / 900, 'lng' => $lng + (($at * 23) % 17 - 8) / 700,
            ]);
        }
    }
}
