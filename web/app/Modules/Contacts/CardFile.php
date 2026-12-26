<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use Illuminate\Support\Str;
use RuntimeException;

/** Reads people from a file of Google Contacts, Outlook, a phone or any table. Nothing in the file is ever run or kept. */
final class CardFile
{
    public const MOST = 5000;

    /** What other programs call each thing, in small letters without marks. The first that has something in it wins. */
    private const NAMES = [
        'name' => ['name', 'fullname', 'displayname', 'contactname', 'fileas'], 'first' => ['firstname', 'givenname', 'first'], 'middle' => ['middlename', 'additionalname'], 'last' => ['lastname', 'familyname', 'surname', 'last'],
        'email' => ['email1value', 'emailaddress', 'email', 'email1', 'mail', 'primaryemail', 'email2value', 'email2address'],
        'phone' => ['mobilephone', 'mobile', 'phone1value', 'phone', 'phonenumber', 'primaryphone', 'cell', 'cellphone', 'businessphone', 'workphone', 'homephone', 'phone2value', 'telephone'],
        'company' => ['company', 'organizationname', 'organization1name', 'organisation', 'organization', 'business', 'agency', 'companyname'], 'note' => ['notes', 'note', 'comments'],
    ];

    /** @return array{people: list<array{name: string, email: string|null, phone: string|null, company: string|null, note: string|null}>, skipped: int} */
    public static function read(string $bytes): array
    {
        $text = self::words($bytes);
        $rows = stripos($text, 'BEGIN:VCARD') !== false ? self::cards($text) : self::table($text);
        $people = [];
        $skipped = 0;

        foreach ($rows as $row) {
            $one = self::person($row);

            if ($one === null) {
                $skipped++;

                continue;
            }

            count($people) < self::MOST || throw new RuntimeException('This file has more than '.number_format(self::MOST).' people. Please split it in two.');
            $people[] = $one;
        }

        return $people === [] ? throw new RuntimeException('We found nobody with a name and an email or phone in this file. Save it as CSV or vCard and try again.') : ['people' => $people, 'skipped' => $skipped];
    }

    /**
     * @param  array<string, string>  $row
     * @return array{name: string, email: string|null, phone: string|null, company: string|null, note: string|null}|null
     */
    private static function person(array $row): ?array
    {
        $clean = fn (string $key, int $most): string => mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $row[$key] ?? '')), 0, $most);
        // Google writes several in one field, with ::: between them.
        $one = fn (string $key): string => trim(explode(':::', $row[$key] ?? '')[0]);
        $email = Contact::mail($one('email'));
        $phone = (string) preg_replace('/[^0-9+() -]/', '', $one('phone'));
        $phone = Contact::key($phone) === null ? null : mb_substr(trim($phone), 0, 40);
        $company = $clean('company', 120);
        $name = $clean('name', 120);
        $name = $name !== '' ? $name : mb_substr(trim(implode(' ', array_filter([$clean('first', 60), $clean('middle', 40), $clean('last', 60)]))), 0, 120);
        $name = $name !== '' ? $name : ($company !== '' ? $company : ($email === null ? '' : Str::before($email, '@')));
        $note = mb_substr(trim((string) preg_replace('/[^\P{C}\n]+/u', '', $row['note'] ?? '')), 0, 2000);

        return $name === '' || ($email === null && $phone === null) ? null : ['name' => $name, 'email' => $email, 'phone' => $phone, 'company' => $company === '' || $company === $name ? null : $company, 'note' => $note === '' ? null : $note];
    }

    /** @return iterable<array<string, string>> */
    private static function table(string $text): iterable
    {
        $in = fopen('php://temp', 'r+') ?: throw new RuntimeException('The file could not be opened.');
        fwrite($in, $text);
        rewind($in);
        $first = (string) fgets($in);
        // Excel in some countries writes a semicolon, and a copied table has tabs.
        $marks = array_map(fn (string $mark): int => substr_count($first, $mark), [',' => ',', ';' => ';', "\t" => "\t"]);
        arsort($marks);
        $mark = (string) array_key_first($marks);
        rewind($in);
        $head = array_map(fn (?string $one): string => (string) preg_replace('/[^a-z0-9]/', '', Str::lower((string) $one)), fgetcsv($in, null, $mark, escape: '') ?: []);
        $at = array_map(fn (array $known): array => array_values(array_filter(array_map(fn (string $one): int|false => array_search($one, $head, true), $known), is_int(...))), self::NAMES);

        if (($at['name'] === [] && $at['first'] === [] && $at['last'] === [] && $at['company'] === []) || ($at['email'] === [] && $at['phone'] === [])) {
            throw new RuntimeException('The first row must name the columns, such as Name, Email and Phone. We did not find these.');
        }

        while (($line = fgetcsv($in, null, $mark, escape: '')) !== false) {
            if ($line === [null]) {
                continue;
            }

            yield array_map(function (array $places) use ($line): string {
                foreach ($places as $place) {
                    if (trim((string) ($line[$place] ?? '')) !== '') {
                        return (string) $line[$place];
                    }
                }

                return '';
            }, $at);
        }

        fclose($in);
    }

    /** @return iterable<array<string, string>> vCard 2.1 to 4.0, as an iPhone, Android, Google and Outlook write it */
    private static function cards(string $text): iterable
    {
        // A long line goes on in the next one, after a space. Old Android ends such a line with "=".
        $text = (string) preg_replace(['/=\R(?=[^\r\n]*)/', '/\R[ \t]/'], '', str_replace("\r\n", "\n", $text));
        $row = [];

        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            $upper = Str::upper($line);

            if ($upper === 'BEGIN:VCARD') {
                $row = [];
            } elseif ($upper === 'END:VCARD') {
                yield $row;
            } elseif (preg_match('/^(?:[\w-]+\.)?([A-Za-z-]+)((?:;[^:]*)?):(.*)$/s', $line, $part) === 1) {
                $value = stripos($part[2], 'QUOTED-PRINTABLE') !== false ? quoted_printable_decode($part[3]) : $part[3];
                $plain = fn (string $one): string => trim(str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $one));

                switch (Str::upper($part[1])) {
                    case 'FN':
                        $row['name'] ??= $plain($value);
                        break;
                    case 'N':
                        $names = array_map($plain, preg_split('/(?<!\\\\);/', $value) ?: []);
                        [$row['last'], $row['first'], $row['middle']] = [$names[0] ?? '', $names[1] ?? '', $names[2] ?? ''];
                        break;
                    case 'EMAIL':
                        $row['email'] ??= $plain($value);
                        break;
                    case 'TEL':
                        $isMobile = preg_match('/CELL|IPHONE|MOBILE/i', $part[2]) === 1;
                        $isMobile || ! isset($row['phone']) ? $row['phone'] = $plain((string) preg_replace('/^tel:/i', '', $value)) : null;
                        break;
                    case 'ORG':
                        $row['company'] ??= trim(str_replace(';', ' ', $plain($value)));
                        break;
                    case 'NOTE':
                        $row['note'] ??= $plain($value);
                        break;
                }
            }
        }
    }

    /** Files come in several alphabets: Outlook often writes the old Windows one, and Excel sometimes UTF-16. */
    private static function words(string $bytes): string
    {
        $text = match (true) {
            str_starts_with($bytes, "\xEF\xBB\xBF") => substr($bytes, 3), str_starts_with($bytes, "\xFF\xFE") => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE'), str_starts_with($bytes, "\xFE\xFF") => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE'),
            mb_check_encoding($bytes, 'UTF-8') => $bytes, default => mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252'),
        };

        return str_contains((string) $text, "\0") ? throw new RuntimeException('This is not a CSV or vCard file. In Excel choose Save as, then CSV.') : (string) $text;
    }
}
