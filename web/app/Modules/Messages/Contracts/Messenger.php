<?php

declare(strict_types=1);

namespace App\Modules\Messages\Contracts;

/** The only way a module sends an email or a text. */
interface Messenger
{
    public function email(string $address, Letter $letter): void;

    public function text(string $phone, string $words): void;

    /** False until an email service is on, so nobody waits for a code that cannot come. */
    public function canEmail(): bool;

    public function canText(): bool;
}
