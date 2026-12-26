<?php

declare(strict_types=1);

namespace App\Platform\Samples;

/** Samples that came later than the first ones. They also reach a test server that has samples already, each only once. */
interface AddsSamples
{
    public function add(): void;
}
