<?php

declare(strict_types=1);

namespace App\Modules\Site\Api;

use App\Platform\Api\HomeCard;
use App\Platform\Api\Shape;
use App\Platform\Support\HomeTime;

final class HomeShape implements Shape
{
    public function of(array $page): array
    {
        $more = $page['page'] ?? null;

        // The page of a home that went away has another form.
        if ($more === null && isset($page['home']['opens'])) {
            return ['gone' => true, 'early' => $page['home']['opens'], 'name' => $page['home']['suburb'], 'homes' => []];
        }

        if ($more === null) {
            return ['gone' => true, 'early' => null, 'name' => $page['name'] ?? '', 'homes' => HomeCard::all($page['homes'] ?? [])];
        }

        $media = fn (string $kind): array => array_values(array_map(fn (array $one): array => ['small' => url($one['urls']['m']), 'large' => url($one['urls']['l']), 'caption' => $one['caption'] ?? null], array_filter($more['media'], fn (array $one): bool => $one['kind'] === $kind && $one['urls'] !== null)));

        return [
            'gone' => false, 'home' => HomeCard::of($page['home']), 'market' => $page['market'], 'ended' => $more['ended'], 'description' => $more['description'], 'features' => $more['features'], 'building' => $more['building'],
            'photos' => $media('photo'), 'plans' => $media('floorplan'), 'video' => $page['page']['video']['link'] ?? null, 'tour' => $page['page']['tour']['link'] ?? null,
            'times' => $more['visits'], 'zone' => HomeTime::zone($page['suburb']['state']), 'auction' => $more['auction'], 'bond' => $more['bond'], 'available' => $more['available'], 'soldOn' => $more['soldOn'], 'phone' => $more['phone'],
            'agent' => $page['agent'] === null ? null : ['id' => $page['agent']['id'], 'name' => $page['agent']['name'], 'photo' => $page['agent']['photo'] === null ? null : url($page['agent']['photo'])],
            'agency' => $page['agency'] === null ? null : ['name' => $page['agency']['name'], 'logo' => $page['agency']['logo'] === null ? null : url($page['agency']['logo']), 'colour' => $page['agency']['colour']],
            'place' => $page['place'], 'visits' => $page['viewing'], 'schools' => ['zoned' => array_map(fn (array $one): array => ['name' => $one['school'], 'about' => $one['stage']], $page['schools']['zoned']), 'near' => array_map(fn (array $one): array => ['name' => $one['name'], 'about' => $one['type'], 'km' => $one['km']], $page['schools']['near'])],
            'byOwner' => $more['byOwner'], 'gift' => $page['gift'], 'early' => $page['early'], 'offers' => $page['offers'], 'link' => url("/property/{$more['slug']}"), 'similar' => HomeCard::all($page['similar']), 'saved' => array_values($page['saved']),
        ];
    }
}
