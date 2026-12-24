<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** The list of all schools, from the file that ACARA publishes each year. */
final class SchoolList
{
    /** What the file calls each thing => what we call it. Compared in small letters, without spaces and marks. */
    private const COLUMNS = [
        'id' => ['acaraid', 'acarasmlid', 'acarasmid'], 'name' => ['schoolname', 'name'], 'suburb' => ['suburb'], 'state' => ['state'], 'postcode' => ['postcode'], 'type' => ['schooltype', 'type'], 'sector' => ['schoolsector', 'sector'], 'lat' => ['latitude', 'lat'], 'lng' => ['longitude', 'lng'],
    ];

    /**
     * Puts the new list in place of the old one in one go. A file with far fewer schools is refused, because it is most likely cut off.
     *
     * @return int how many schools
     */
    public function load(string $file): int
    {
        $from = fopen($file, 'r') ?: throw new RuntimeException('The file could not be opened.');
        $names = array_map(fn (?string $one): string => (string) preg_replace('/[^a-z]/', '', Str::lower((string) $one)), fgetcsv($from, escape: '') ?: []);
        $at = array_map(fn (array $known): int|false => array_find_key($names, fn (string $name): bool => in_array($name, $known, true)) ?? false, self::COLUMNS);
        $status = array_search('status', $names, true);
        $missing = array_keys(array_filter($at, fn (int|false $one): bool => $one === false));

        if ($missing !== []) {
            throw new RuntimeException('This file has no column for: '.implode(', ', $missing).'. Save it as CSV with the names in the first row.');
        }

        return DB::transaction(function () use ($from, $at, $status): int {
            $before = DB::table('place_schools')->count();
            DB::table('place_schools')->delete();
            $rows = [];

            while (($line = fgetcsv($from, escape: '')) !== false) {
                $one = $this->school(array_map(fn (int|false $column): string => trim((string) ($line[(int) $column] ?? '')), $at));

                if ($one !== null && ($status === false || ! in_array(Str::lower(trim((string) ($line[$status] ?? ''))), ['closed', 'proposed'], true))) {
                    $rows[(string) $line[(int) $at['id']]] = $one;
                }
            }

            fclose($from);

            foreach (array_chunk($rows, 1000) as $some) {
                DB::table('place_schools')->insert($some);
            }

            if ($rows === [] || count($rows) < $before / 2) {
                throw new RuntimeException(count($rows).' schools were found in this file, and we have '.$before.' now. Please check the file.');
            }

            return count($rows);
        });
    }

    /**
     * @param  array<string, string>  $one
     * @return array<string, int|float|string|CarbonInterface>|null
     */
    private function school(array $one): ?array
    {
        [$lat, $lng] = [(float) $one['lat'], (float) $one['lng']];

        // Without a place it cannot be near a home.
        if (! ctype_digit($one['id']) || $one['name'] === '' || $lat > -8 || $lat < -45 || $lng < 95 || $lng > 169) {
            return null;
        }

        $sector = Str::lower($one['sector']);
        $name = mb_substr($one['name'], 0, 160);

        return [
            'id' => (int) $one['id'], 'slug' => Str::limit(Str::slug("{$name} {$one['suburb']} {$one['state']}"), 200, '')."-{$one['id']}", 'name' => $name, 'suburb' => mb_substr($one['suburb'], 0, 80), 'state' => mb_substr(Str::upper($one['state']), 0, 3), 'postcode' => mb_substr(str_pad($one['postcode'], 4, '0', STR_PAD_LEFT), 0, 4),
            'type' => in_array($type = Str::lower($one['type']), ['primary', 'secondary', 'combined', 'special'], true) ? $type : 'combined',
            'sector' => match (true) {
                in_array($sector, ['gov', 'government'], true) => 'government', str_starts_with($sector, 'cath') => 'catholic', str_starts_with($sector, 'indep') => 'independent', default => 'other',
            },
            'lat' => $lat, 'lng' => $lng, 'loaded_at' => now(),
        ];
    }
}
