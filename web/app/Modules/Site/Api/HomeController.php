<?php

declare(strict_types=1);

namespace App\Modules\Site\Api;

use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Site\PropertyController;
use Illuminate\Contracts\Container\Container;

/** The app knows a home by its number. The page wants its whole address. */
final readonly class HomeController
{
    public function __construct(private PublicHomes $homes, private Container $container) {}

    public function __invoke(int $id): mixed
    {
        return $this->container->call([$this->container->make(PropertyController::class), 'show'], ['slug' => $this->homes->page($id)['slug'] ?? "home-{$id}"]);
    }
}
