<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use RuntimeException;

/** The virus check did not say yes or no, so the file is not accepted. */
final class NoAnswer extends RuntimeException {}
