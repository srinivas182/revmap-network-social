<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Platform\Overview\ProvidesOverview;
use App\Platform\Overview\Task;
use Illuminate\Support\Str;

final class AdvertsOverview implements ProvidesOverview
{
    public function kpis(): array
    {
        return [];
    }

    public function tasks(): array
    {
        $count = Advert::query()->where('status', 'waiting')->count();

        return $count === 0 ? [] : [new Task("{$count} ".Str::plural('advert', $count).' to approve', 'They are paid and wait for your yes.', 'Look', '/admin/adverts', 'warn', 2)];
    }
}
