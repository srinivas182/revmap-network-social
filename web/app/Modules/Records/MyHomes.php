<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Records\Contracts\OwnHomes;
use App\Modules\Sellers\Contracts\OwnerCards;
use App\Platform\Features\Features;

final readonly class MyHomes implements OwnHomes
{
    public function __construct(private OwnerCards $cards, private Features $features) {}

    public function of(User $user): array
    {
        if (! $this->features->enabled('module.records', $user)) {
            return [];
        }

        $records = Record::query()->with(['rooms', 'photos'])->where('user_id', $user->id)->get()->keyBy('card_id');
        $homes = [];

        foreach ($this->cards->of($user) as $card) {
            $record = $records->get($card['id']);

            if ($record === null || $card['isForOther']) {
                continue;
            }

            $front = RecordsController::front($record);
            $homes[$card['id']] = [
                'id' => $card['id'], 'address' => $card['address'], 'suburb' => (string) $card['facts']['suburb'], 'state' => (string) $card['facts']['state'], 'postcode' => (string) $card['facts']['postcode'], 'photo' => $front === null ? null : "/property-card/photos/{$front}?small=1",
                'beds' => $card['facts']['beds'], 'baths' => $card['facts']['baths'], 'cars' => $card['facts']['cars'], 'land' => $card['facts']['land_m2'], 'house' => $record->house_m2,
                'rooms' => array_values($record->rooms->filter(fn (Room $one): bool => $one->area() !== null)->map(fn (Room $one): array => ['name' => $one->title(), 'area' => (float) $one->area()])->all()),
            ];
        }

        return $homes;
    }
}
