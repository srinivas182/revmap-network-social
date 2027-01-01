<?php

declare(strict_types=1);

namespace App\Modules\Tools;

use App\Models\User;
use App\Modules\Tools\Contracts\HomesElsewhere;
use App\Platform\Features\Features;
use Illuminate\Contracts\Container\Container;

final readonly class Elsewhere implements HomesElsewhere
{
    public function __construct(private Container $container, private Features $features) {}

    public function in(User $user, array $folderIds): array
    {
        if ($folderIds === [] || ! $this->features->enabled('tools.checks', $user)) {
            return [];
        }

        $places = $this->container->make(Places::class);
        $homes = SeenHome::query()->with('user:id,name')->whereIn('folder_id', $folderIds)->whereNull('listing_id')->latest('id')->limit(200)->get();
        $mine = HomeCheck::query()->where('user_id', $user->id)->whereIn('seen_id', $homes->modelKeys())->get()->keyBy('seen_id');
        $found = [];

        foreach ($homes as $one) {
            $found[(int) $one->folder_id][] = ['at' => "s{$one->id}", 'address' => $one->address, 'link' => $one->link, 'price' => $one->price ?? '', 'photo' => $places->seen($one, $user)->card['photos'][0] ?? null, 'score' => $mine->get($one->id)?->score(), 'by' => $one->user->firstName(), 'mine' => $one->user_id === $user->id];
        }

        return $found;
    }
}
