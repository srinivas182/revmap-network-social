<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

/** Turns speech into words. It hears only; what the words mean is decided elsewhere. */
interface Listener
{
    public function isReady(): bool;

    /**
     * @param  string  $sound  the bytes of the recording; they are kept nowhere
     * @param  string  $end  the ending of the file, such as webm
     * @param  list<string>  $hints  words that may be said, such as names of suburbs. Never the name of a person
     * @return array{text: string, seconds: float|null}|null null when nobody answered
     */
    public function hear(string $sound, string $end, array $hints): ?array;
}
