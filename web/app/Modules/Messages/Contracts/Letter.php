<?php

declare(strict_types=1);

namespace App\Modules\Messages\Contracts;

/** The words of one email. The design is added when it is sent. */
final readonly class Letter
{
    /** @param list<string> $lines */
    public function __construct(
        public string $subject,
        public string $title,
        public string $firstName,
        public array $lines,
        public ?string $code = null,
        public ?string $button = null,
        public ?string $link = null,
        public ?string $note = null,
    ) {}
}
