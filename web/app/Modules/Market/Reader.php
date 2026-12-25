<?php

declare(strict_types=1);

namespace App\Modules\Market;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/** Reads the lists as the government publishes them. A line that we do not understand is counted and left out, never guessed. */
final class Reader
{
    /** @var array<string, list<string>> name in one state => suburbs */
    private array $names = [];

    /** @return array{rows: int, skipped: int, first: string|null, last: string|null} */
    public function read(Load $file, string $path): array
    {
        return match (true) {
            $file->what === 'middles' => $this->middles($file, $path),
            $file->state === 'NSW' && ! str_ends_with(Str::lower($file->name), '.csv') => $this->nsw($file, $path),
            default => $this->sales($file, $path),
        };
    }

    /** @return array{rows: int, skipped: int, first: string|null, last: string|null} */
    private function middles(Load $file, string $path): array
    {
        $heads = [];
        $rows = [];
        $skipped = 0;
        $before = [];
        $place = 0;

        foreach ($this->lines($path) as $cells) {
            if ($heads === []) {
                if (preg_match('/^(locality|suburb|place)/i', trim((string) ($cells[0] ?? ''))) === 1) {
                    // Some sheets put the months on one line and the year on the next.
                    foreach ($cells as $at => $head) {
                        $heads[$at] = $this->period(trim(($before[$at] ?? '').' '.$head));
                    }

                    $heads = array_filter($heads);
                    $heads !== [] || throw new RuntimeException('The line with Locality has no years or quarters.');
                }

                // Rents come in pairs for each quarter, a count and a middle, with the quarter one line higher.
                if ($heads === [] && count(preg_grep('/^\s*median\s*$/i', array_map(strval(...), $cells)) ?: []) >= 1) {
                    $period = null;

                    foreach ($cells as $at => $head) {
                        $period = $this->period((string) ($before[$at] ?? '')) ?? $period;

                        if ($period !== null && preg_match('/^\s*median\s*$/i', (string) $head) === 1) {
                            $heads[$at] = $period;
                        }
                    }

                    // The name stands just before the first pair. A region can stand before the name.
                    $place = max(0, (int) array_key_first(array_filter($cells, fn (?string $one): bool => preg_match('/^\s*(count|median)\s*$/i', (string) $one) === 1)) - 1);
                }

                $before = $cells;

                continue;
            }

            $name = trim((string) ($cells[$place] ?? ''));

            if ($name === '' || strcasecmp($name, 'Group Total') === 0) {
                continue;
            }

            $slugs = $this->called($name, $file->state);
            $slugs !== [] || $skipped++;

            foreach ($heads as $at => $period) {
                $price = (int) preg_replace('/[^0-9]/', '', explode('.', (string) ($cells[$at] ?? ''))[0]);

                // Rents are a few hundred dollars, homes many thousands. A dash or a star is no price.
                foreach ($price >= 50 ? $slugs : [] as $slug) {
                    $rows["{$slug}|{$period[0]}|{$period[1]}"] = ['file_id' => $file->id, 'suburb' => $slug, 'kind' => (string) $file->kind, 'span' => $period[0], 'ends_on' => $period[1], 'price' => $price];
                }
            }
        }

        $heads !== [] || throw new RuntimeException('There is no line that starts with Locality or Suburb, and none with Median.');
        $rows !== [] || throw new RuntimeException('No suburb in this file is known. Load the addresses first, under Integrations.');

        foreach (array_chunk(array_values($rows), 1000) as $some) {
            DB::table('market_middles')->upsert($some, ['suburb', 'kind', 'span', 'ends_on'], ['file_id', 'price']);
        }

        $days = array_column($rows, 'ends_on');

        return ['rows' => count($rows), 'skipped' => $skipped, 'first' => min($days), 'last' => max($days)];
    }

    /** @return array{0: string, 1: string}|null quarter or year, and its last day */
    private function period(string $head): ?array
    {
        $head = Str::lower($head);

        // A column with a change or a number of sales is not a price.
        if (preg_match('/(%|change|no\.? of|number|count|sales)/', $head) === 1 || preg_match('/(20\d{2}|19\d{2})/', $head, $year) !== 1) {
            return null;
        }

        $quarter = match (true) {
            preg_match('/q([1-4])/', $head, $found) === 1 => (int) $found[1], str_contains($head, 'oct') || str_contains($head, 'dec') => 4, str_contains($head, 'jul') || str_contains($head, 'sep') => 3, str_contains($head, 'apr') || str_contains($head, 'jun') => 2, str_contains($head, 'jan') || str_contains($head, 'mar') => 1, default => null,
        };

        return [$quarter === null ? 'year' : 'quarter', CarbonImmutable::parse(sprintf('%d-%02d-01', (int) $year[1], ($quarter ?? 4) * 3))->endOfMonth()->toDateString()];
    }

    /** @return array{rows: int, skipped: int, first: string|null, last: string|null} */
    private function nsw(Load $file, string $path): array
    {
        return $this->keep($file, (function () use ($path): iterable {
            foreach ($this->dats($path) as $text) {
                foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
                    $one = array_map(trim(...), explode(';', $line));

                    if ($one[0] !== 'B' || count($one) < 19) {
                        continue;
                    }

                    $land = is_numeric($one[11]) ? (int) round((float) $one[11] * ($one[12] === 'H' ? 10_000 : 1)) : null;
                    $kind = match (true) {
                        $one[17] === 'V' => 'land', $one[17] !== 'R' => null, $one[19] !== '' || $one[6] !== '' => 'unit', default => 'house'
                    };
                    // Only the sale of a whole home. A part of one says nothing about its price.
                    $isWhole = in_array((int) ($one[22] ?? 0), [0, 100], true);
                    yield ['ref' => implode('-', [$one[2], $one[13], $one[23] ?? $one[3]]), 'unit' => $one[6], 'number' => $one[7], 'street' => $one[8], 'suburb' => $one[9], 'postcode' => $one[10], 'price' => $one[15], 'date' => $one[13], 'kind' => $isWhole ? $kind : null, 'land' => $kind === 'unit' ? null : $land];
                }
            }
        })());
    }

    /**
     * The NSW file for a year holds a zip for each week, and that holds a file for each district.
     *
     * @return iterable<string>
     */
    private function dats(string $path, int $deep = 0): iterable
    {
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            $deep === 0 && filesize($path) < 200 * 1024 ** 2 ? yield (string) file_get_contents($path) : throw new RuntimeException('This file could not be read.');

            return;
        }

        try {
            for ($at = 0; $at < $zip->numFiles; $at++) {
                $about = $zip->statIndex($at);
                $name = Str::lower((string) ($about['name'] ?? ''));

                if (($about['size'] ?? 0) > 200 * 1024 ** 2) {
                    throw new RuntimeException('One part of this file is too large.');
                }

                if (str_ends_with($name, '.dat')) {
                    yield (string) $zip->getFromIndex($at);
                } elseif (str_ends_with($name, '.zip') && $deep < 2) {
                    $inner = tempnam(sys_get_temp_dir(), 'sre') ?: throw new RuntimeException('There is no room to unpack this file.');

                    try {
                        file_put_contents($inner, $zip->getFromIndex($at));
                        yield from $this->dats($inner, $deep + 1);
                    } finally {
                        @unlink($inner);
                    }
                }
            }
        } finally {
            $zip->close();
        }
    }

    /** @return array{rows: int, skipped: int, first: string|null, last: string|null} */
    private function sales(Load $file, string $path): array
    {
        return $this->keep($file, (function () use ($path): iterable {
            $heads = null;

            foreach ($this->lines($path) as $cells) {
                if ($heads === null) {
                    $heads = array_map(fn (?string $one): string => (string) preg_replace('/[^a-z]/', '', Str::lower((string) $one)), $cells);
                    array_diff(['suburb', 'postcode', 'price', 'date'], $heads) === [] || throw new RuntimeException('The first line must name at least suburb, postcode, price and date.');

                    continue;
                }

                $one = array_combine($heads, array_pad(array_slice($cells, 0, count($heads)), count($heads), null));
                $type = Str::lower((string) ($one['type'] ?? 'house'));
                $address = trim((string) ($one['address'] ?? ''));
                preg_match('/^(?:(?:unit\s+)?([\w]+)\s*\/\s*)?(\d+[a-z]?(?:-\d+[a-z]?)?)\s+(.+)$/i', $address, $part);
                yield ['ref' => $one['id'] ?? md5(implode('|', [$address, $one['suburb'], $one['price'], $one['date']])), 'unit' => $part[1] ?? '', 'number' => $part[2] ?? '', 'street' => $part[3] ?? $address, 'suburb' => $one['suburb'], 'postcode' => $one['postcode'], 'price' => $one['price'], 'date' => $one['date'],
                    'kind' => match (true) {
                        Str::contains($type, ['land', 'vacant']) => 'land', Str::contains($type, ['unit', 'apart', 'flat', 'town', 'villa', 'studio', 'duplex']) => 'unit', Str::contains($type, ['house', 'home', 'terrace']) => 'house', default => null
                    }, 'land' => $one['land'] ?? null, 'beds' => $one['beds'] ?? null, 'baths' => $one['baths'] ?? null, 'cars' => $one['cars'] ?? null];
            }
        })());
    }

    /**
     * @param  iterable<array<string, mixed>>  $found
     * @return array{rows: int, skipped: int, first: string|null, last: string|null}
     */
    private function keep(Load $file, iterable $found): array
    {
        [$rows, $total, $skipped, $first, $last] = [[], 0, 0, null, null];
        $save = fn (array $some): int => DB::table('market_sales')->upsert(array_values($some), ['state', 'ref'], ['file_id', 'same', 'address', 'suburb', 'postcode', 'kind', 'price', 'sold_on', 'land', 'beds', 'baths', 'cars']);
        $whole = fn (mixed $value, int $most): ?int => is_numeric($value) && $value >= 0 && $value <= $most ? (int) round((float) $value) : null;

        foreach ($found as $one) {
            $price = (int) preg_replace('/[^0-9]/', '', explode('.', (string) $one['price'])[0]);
            $day = rescue(fn (): ?CarbonImmutable => match (1) {
                preg_match('/^\d{8}$/', (string) $one['date']) => CarbonImmutable::createFromFormat('!Ymd', (string) $one['date']), preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $one['date']) => CarbonImmutable::parse(substr((string) $one['date'], 0, 10)), preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', (string) $one['date']) => CarbonImmutable::createFromFormat('!d/m/Y', (string) $one['date']), default => null
            }, null, false);
            $postcode = str_pad(trim((string) $one['postcode']), 4, '0', STR_PAD_LEFT);

            if ($one['kind'] === null || $price < 20_000 || $price > 1_000_000_000 || $day === null || $day->isFuture() || $day->year < 1990 || preg_match('/^\d{4}$/', $postcode) !== 1 || blank($one['suburb'])) {
                $skipped++;

                continue;
            }

            $name = Str::title(Str::lower(trim((string) $one['suburb'])));
            $street = Str::title(Str::lower(trim((string) $one['street'])));
            $ref = mb_substr((string) $one['ref'], 0, 100);
            $rows[$ref] = ['file_id' => $file->id, 'ref' => $ref, 'same' => Sale::mark((string) $one['unit'], (string) $one['number'], $street, $postcode, $price), 'address' => mb_substr(trim((filled($one['unit']) ? "{$one['unit']}/" : '')."{$one['number']} {$street}").", {$name} {$file->state} {$postcode}", 0, 200),
                'suburb' => Str::slug("{$name} {$file->state} {$postcode}"), 'state' => $file->state, 'postcode' => $postcode, 'kind' => $one['kind'], 'price' => $price, 'sold_on' => $day->toDateString(), 'land' => $whole($one['land'] ?? null, 100_000_000), 'beds' => $whole($one['beds'] ?? null, 30), 'baths' => $whole($one['baths'] ?? null, 30), 'cars' => $whole($one['cars'] ?? null, 30)];
            [$total, $first, $last] = [$total + 1, min($first ?? $day->toDateString(), $day->toDateString()), max($last ?? $day->toDateString(), $day->toDateString())];

            if (count($rows) >= 1000) {
                $save($rows);
                $rows = [];
            }
        }

        $rows === [] || $save($rows);
        $total > 0 || throw new RuntimeException('There is no sale in this file that we can read.');

        return ['rows' => $total, 'skipped' => $skipped, 'first' => $first, 'last' => $last];
    }

    /** @return iterable<list<string|null>> */
    private function lines(string $path): iterable
    {
        $in = fopen($path, 'r') ?: throw new RuntimeException('This file could not be read.');

        try {
            while (($cells = fgetcsv($in, escape: '')) !== false) {
                isset($cells[0]) && $cells[0] = (string) preg_replace('/^\xEF\xBB\xBF/', '', $cells[0]);
                yield $cells;
            }
        } finally {
            fclose($in);
        }
    }

    /** @return list<string> a name can be in two postcodes, and the file does not say which */
    private function called(string $name, string $state): array
    {
        if ($this->names === []) {
            foreach (DB::table('place_suburbs')->where('state', $state)->get(['name', 'slug']) as $one) {
                $this->names[Str::lower($one->name)][] = (string) $one->slug;
            }
        }

        return $this->names[Str::lower(trim((string) preg_replace('/\s+/', ' ', $name)))] ?? [];
    }
}
