<?php

declare(strict_types=1);

namespace App\Modules\Regions;

use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Str;

/** Made-up people who wait in some suburbs, so HQ sees where to go next. */
final readonly class RegionsSamples implements AddsSamples, ProvidesSamples
{
    private const WHERE = [['Ballarat', 'VIC', '3350', 41], ['Bendigo', 'VIC', '3550', 33], ['Newtown', 'NSW', '2042', 26], ['Frankston', 'VIC', '3199', 19], ['Toowoomba', 'QLD', '4350', 12], ['Fremantle', 'WA', '6160', 8]];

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
        if (Waiting::query()->exists()) {
            return;
        }

        foreach (self::WHERE as [$name, $state, $postcode, $people]) {
            $slug = Str::slug("{$name} {$state} {$postcode}");

            for ($at = 0; $at < $people; $at++) {
                $email = "waits.{$slug}.{$at}@example.test";
                Waiting::query()->create(['slug' => $slug, 'suburb' => $name, 'state' => $state, 'postcode' => $postcode, 'what' => array_keys(Waiting::WHAT)[$at % 7 === 0 ? 2 : $at % 3 % 2], 'email' => $email, 'person' => Waiting::mark($email), 'token' => Str::random(40), 'created_at' => now()->subDays($at)]);
            }
        }
    }
}
