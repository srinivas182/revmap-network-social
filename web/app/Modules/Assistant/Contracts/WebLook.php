<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Contracts;

/** AI that searches the public web. Send it only what anyone may know, never a name, phone or email of a person. */
interface WebLook
{
    public function isReady(): bool;

    /**
     * SRE pays for it, inside the limits of free AI help.
     *
     * @return array{text: string, sources: list<array{title: string, url: string}>}|null null when AI is off, over the limit or not answering
     */
    public function find(Task $task, string $rules, string $question): ?array;
}
