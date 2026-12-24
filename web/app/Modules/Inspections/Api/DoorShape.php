<?php

declare(strict_types=1);

namespace App\Modules\Inspections\Api;

use App\Platform\Api\Shape;

final class DoorShape implements Shape
{
    public function of(array $page): array
    {
        return $page['home'] === null ? ['open' => false] : ['open' => true, 'address' => $page['home']['address'], 'host' => $page['home']['host'], 'agreement' => $page['agreement'], 'person' => $page['person']];
    }
}
