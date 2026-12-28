<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Finds the table of addresses in what we were given: the table itself, the ZIP of Geoscape, or a ZIP around that ZIP,
 * which is what a browser makes of two files. The table is read straight from the ZIP, so a name inside it can
 * never choose where a file is written, and the whole country does not need its room on the disk twice.
 */
final class AddressFile
{
    private const MOST_BYTES = 6 * 1024 ** 3;

    /** @return string what places:load can open */
    public static function open(string $file, string $folder, bool $mayBeInside = true): string
    {
        $zip = new ZipArchive;

        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            return $file;
        }

        try {
            $names = array_map(fn (int $at): string => (string) $zip->getNameIndex($at), $zip->numFiles > 0 ? range(0, min(5000, $zip->numFiles) - 1) : []);
            $table = array_find($names, fn (string $name): bool => Str::endsWith(Str::lower($name), 'core.psv'));

            if ($table !== null) {
                return "zip://{$file}#{$table}";
            }

            $inside = array_find($names, fn (string $name): bool => Str::endsWith(Str::lower($name), '.zip') && Str::contains(Str::lower($name), 'core'));

            if ($inside === null || ! $mayBeInside) {
                throw new RuntimeException('There is no GNAF_CORE.psv in this file. Choose the ZIP with G-NAF-CORE in its name.');
            }

            $from = $zip->getStream($inside) ?: throw new RuntimeException('The file inside could not be read.');
            $path = "{$folder}/inside.zip";
            $to = fopen($path, 'w') ?: throw new RuntimeException('There is no room for the file.');
            $size = (int) stream_copy_to_stream($from, $to, self::MOST_BYTES + 1);
            fclose($to);
            fclose($from);

            if ($size > self::MOST_BYTES) {
                throw new RuntimeException('The file inside is larger than 6 GB.');
            }
        } finally {
            $zip->close();
        }

        return self::open($path, $folder, false);
    }
}
