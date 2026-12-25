<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use RuntimeException;

/** Airwallex understood us and said no. Trying the same again does not help. */
final class Refused extends RuntimeException {}
