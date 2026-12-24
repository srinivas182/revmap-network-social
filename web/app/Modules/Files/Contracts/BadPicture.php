<?php

declare(strict_types=1);

namespace App\Modules\Files\Contracts;

use RuntimeException;

/** The words are safe to show to the person who sent it. */
final class BadPicture extends RuntimeException {}
