<?php

declare(strict_types=1);

namespace App\Platform\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** A table for Excel. */
final class Sheet
{
    /**
     * @param  list<string>  $head
     * @param  iterable<list<string|int|float|null>>  $rows
     */
    public static function download(string $name, array $head, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($head, $rows): void {
            $out = fopen('php://output', 'w');

            if ($out === false) {
                return;
            }

            fputcsv($out, $head, escape: '');

            foreach ($rows as $row) {
                // Words that start like a formula must stay words in Excel. Numbers may be negative.
                fputcsv($out, array_map(fn (string|int|float|null $cell): string|int|float|null => is_string($cell) && preg_match('/^[=+\-@\t]/', $cell) === 1 ? "'{$cell}" : $cell, $row), escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
