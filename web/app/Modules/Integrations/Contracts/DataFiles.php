<?php

declare(strict_types=1);

namespace App\Modules\Integrations\Contracts;

/** Official files that the platform fetches by itself. The page that uses a file can start it with one press. */
interface DataFiles
{
    /** @return array{on: bool, note: string|null, values: array<string, string>} what is saved, or what we suggest */
    public function state(string $service): array;

    /**
     * Saves, tests and switches on. The loading then goes on by itself.
     *
     * @param  array<string, string>  $values
     * @return string|null what is wrong; null when it has started
     */
    public function start(string $service, array $values): ?string;

    /**
     * Somebody gave us the file by hand, and it is read. The service counts as connected.
     *
     * @param  array<string, string>  $values
     */
    public function given(string $service, array $values, string $note): void;
}
