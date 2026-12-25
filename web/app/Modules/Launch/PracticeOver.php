<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use RuntimeException;

/** Ends a practice, so the database takes everything back. */
final class PracticeOver extends RuntimeException {}
