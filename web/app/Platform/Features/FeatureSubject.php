<?php

declare(strict_types=1);

namespace App\Platform\Features;

interface FeatureSubject
{
    public function isTeam(): bool;

    public function isPilot(): bool;
}
