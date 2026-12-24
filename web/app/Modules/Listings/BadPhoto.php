<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use RuntimeException;

/** The photo itself is wrong, so trying again will not help. */
final class BadPhoto extends RuntimeException {}
