<?php

declare(strict_types=1);

namespace App\Platform\Net;

use RuntimeException;

/** Trying again will not help: the address is wrong, closed or not allowed. */
final class RefusedFile extends RuntimeException {}
