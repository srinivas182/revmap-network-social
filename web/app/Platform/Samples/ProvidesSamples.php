<?php

declare(strict_types=1);

namespace App\Platform\Samples;

/** A module that can fill itself with made-up people and homes, so testers have something to test. */
interface ProvidesSamples
{
    /** Low numbers go first: people before homes, homes before questions. */
    public function order(): int;

    public function samples(Cast $cast): void;
}
