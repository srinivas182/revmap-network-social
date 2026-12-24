<?php

declare(strict_types=1);

namespace App\Modules\Places;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Loads the official address file, G-NAF Core by Geoscape Australia. Its licence
 * allows this use when we name the source, and forbids using it to send mail.
 */
final class LoadPlaces extends Command
{
    private const NEEDS = ['ADDRESS_DETAIL_PID', 'FLAT_NUMBER', 'NUMBER_FIRST', 'STREET_NAME', 'STREET_TYPE', 'STREET_SUFFIX', 'LOCALITY_NAME', 'STATE', 'POSTCODE', 'ALIAS_PRINCIPAL', 'LONGITUDE', 'LATITUDE'];

    private const BATCH = 2000;

    protected $signature = 'places:load {file : The GNAF_CORE.psv file} {--state=* : Only these states, such as VIC}';

    protected $description = 'Load addresses and suburbs from G-NAF Core';

    public function handle(): int
    {
        $file = @fopen((string) $this->argument('file'), 'r');

        if ($file === false) {
            $this->error('We could not open this file.');

            return self::FAILURE;
        }

        $names = array_map(fn (?string $name): string => trim((string) $name, "\u{FEFF} \""), fgetcsv($file, null, '|', escape: '') ?: []);
        $missing = array_diff(self::NEEDS, $names);

        if ($missing !== []) {
            $this->error('This is not a G-NAF Core file. Missing: '.implode(', ', $missing));

            return self::FAILURE;
        }

        $states = (array) $this->option('state');
        $rows = [];
        $total = 0;

        while (($line = fgetcsv($file, null, '|', escape: '')) !== false) {
            if (count($line) !== count($names)) {
                continue;
            }

            $one = array_map(strval(...), array_combine($names, $line));

            // An alias is a second name for an address we already have.
            if ($one['ALIAS_PRINCIPAL'] === 'A' || $one['NUMBER_FIRST'] === '' || $one['STREET_NAME'] === '' || $one['POSTCODE'] === '' || ($states !== [] && ! in_array($one['STATE'], $states, true))) {
                continue;
            }

            $street = trim("{$one['STREET_NAME']} {$one['STREET_TYPE']} {$one['STREET_SUFFIX']}");
            $rows[$one['ADDRESS_DETAIL_PID']] = [
                'pid' => $one['ADDRESS_DETAIL_PID'], 'unit' => $one['FLAT_NUMBER'] === '' ? null : Str::lower($one['FLAT_NUMBER']), 'number' => $one['NUMBER_FIRST'], 'street' => Str::title(Str::lower($street)),
                'suburb' => Str::title(Str::lower($one['LOCALITY_NAME'])), 'state' => $one['STATE'], 'postcode' => $one['POSTCODE'],
                'typed' => Words::plain($one['NUMBER_FIRST']).' '.Words::street($street).' '.Words::plain($one['LOCALITY_NAME'])." {$one['POSTCODE']}", 'lat' => (float) $one['LATITUDE'], 'lng' => (float) $one['LONGITUDE'],
            ];

            if (count($rows) === self::BATCH) {
                $total += $this->save($rows);
                $rows = [];
            }
        }

        fclose($file);
        $total += $this->save($rows);
        $this->suburbs();
        $this->info(number_format($total).' addresses and '.number_format(DB::table('place_suburbs')->count()).' suburbs are ready.');

        return self::SUCCESS;
    }

    /** @param array<string, array<string, mixed>> $rows */
    private function save(array $rows): int
    {
        DB::table('place_addresses')->upsert(array_values($rows), ['pid']);

        return count($rows);
    }

    /** The middle of a suburb is the middle of its homes, so it never lands in a lake or a forest. */
    private function suburbs(): void
    {
        DB::statement("
            insert into place_suburbs (slug, name, state, postcode, lat, lng, homes)
            select trim(both '-' from regexp_replace(lower(suburb || ' ' || state || ' ' || postcode), '[^a-z0-9]+', '-', 'g')), min(suburb), state, postcode,
                percentile_cont(0.5) within group (order by lat), percentile_cont(0.5) within group (order by lng), count(*)
            from place_addresses group by lower(suburb), state, postcode, 1
            on conflict (slug) do update set lat = excluded.lat, lng = excluded.lng, homes = excluded.homes");
    }
}
