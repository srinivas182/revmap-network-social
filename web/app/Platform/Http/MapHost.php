<?php

declare(strict_types=1);

namespace App\Platform\Http;

/** Says from which one address the browser may read the background of a map. The module of outside services answers. */
interface MapHost
{
    public function host(): ?string;
}
