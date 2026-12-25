<?php

declare(strict_types=1);

namespace App\Modules\Offers\Api;

use App\Platform\Api\Shape;

/** One screen for each side: the app looks at "offers" to know if this person sells the home. */
final class RoundShape implements Shape
{
    public function of(array $page): array
    {
        $home = $page['home'];

        return [
            ...array_intersect_key($page, array_flip(['round', 'now', 'rules', 'conditions', 'others'])), 'home' => [...$home, 'photo' => is_string($home['photo']) ? url($home['photo']) : null],
            'agreement' => $page['agreement'] ?? null, 'mine' => $page['mine'] ?? null, 'offers' => $page['offers'] ?? null, 'isSeller' => $page['isSeller'] ?? false, 'sellers' => $page['sellers'] ?? [], 'proposed' => $page['proposed'] ?? null, 'chosen' => $page['chosen'] ?? null,
        ];
    }
}
