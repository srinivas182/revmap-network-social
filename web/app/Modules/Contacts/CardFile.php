<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Reads the people from a file that a CRM wrote. Each CRM names its columns in its own way. Nothing in the file is ever run or kept. */
final class CardFile
{
    public const MOST = 20000;

    /** What CRMs call each thing, in small letters without marks. The first that has something in it wins. */
    private const NAMES = [
        'name' => ['name', 'fullname', 'displayname', 'contactname', 'contact', 'clientname'], 'first' => ['firstname', 'givenname', 'first', 'contactfirstname', 'preferredname'], 'last' => ['lastname', 'familyname', 'surname', 'last', 'contactlastname'],
        'email' => ['email', 'emailaddress', 'primaryemail', 'email1', 'contactemail', 'email1value', 'personalemail', 'email2', 'workemail'],
        'phone' => ['mobile', 'mobilephone', 'mobilenumber', 'phonemobile', 'mobile1', 'phone', 'phonenumber', 'primaryphone', 'cell', 'homephone', 'phonehome', 'workphone', 'businessphone', 'phonework', 'telephone', 'phone1value'],
        'company' => ['company', 'companyname', 'organisation', 'organization', 'business'], 'note' => ['notes', 'note', 'comments', 'comment'],
        'address' => ['address', 'streetaddress', 'address1', 'mailingaddress', 'postaladdress', 'mailingstreet', 'street', 'residentialaddress'], 'suburb' => ['suburb', 'city', 'mailingsuburb', 'mailingcity', 'postalsuburb', 'town', 'locality'], 'state' => ['state', 'mailingstate', 'postalstate'], 'postcode' => ['postcode', 'mailingpostcode', 'postalpostcode', 'zip', 'postalcode'],
        'tags' => ['tags', 'tag', 'categories', 'category', 'groups', 'contacttype', 'contacttypes', 'type', 'classification', 'labels', 'lists'],
        'birthday' => ['birthday', 'dateofbirth', 'dob', 'birthdate'], 'bought_on' => ['settlementdate', 'purchasesettlementdate', 'purchasedate', 'boughton', 'datebought', 'datepurchased', 'lastpurchasedate', 'homeanniversary', 'purchased'], 'sold_on' => ['solddate', 'saledate', 'datesold', 'soldon', 'lastsaledate', 'salesettlementdate', 'sold'],
        'appraised_on' => ['appraisaldate', 'lastappraisal', 'lastappraisaldate', 'dateappraised', 'appraised', 'appraisal'], 'last_on' => ['lastcontacted', 'lastcontact', 'lastcontactdate', 'lastactivity', 'lastactivitydate', 'datelastcontacted', 'lastcontacteddate'],
        'lease_from' => ['leasestart', 'leasestartdate', 'leasefrom', 'moveindate', 'movein', 'tenancystart', 'tenancystartdate'], 'lease_until' => ['leaseend', 'leaseenddate', 'leaseexpiry', 'leaseexpirydate', 'leaseto', 'leaseexpires', 'tenancyend', 'tenancyenddate'],
        'agent' => ['agentemail', 'assignedtoemail', 'owneremail', 'agent', 'assignedto', 'assignedagent', 'contactowner', 'owner', 'primaryagent', 'salesperson', 'consultant', 'recordowner'], 'external_id' => ['contactid', 'recordid', 'crmid', 'id', 'uniqueid'],
        'in' => ['emailoptin', 'optin', 'subscribed', 'marketingconsent', 'emailconsent', 'consent', 'marketingoptin', 'receiveemails', 'emailsubscribed'], 'out' => ['unsubscribed', 'optout', 'emailoptout', 'donotemail', 'donotcontact', 'dnm', 'emailunsubscribed', 'marketingoptout', 'nomarketing'],
        'suburbs' => ['preferredsuburbs', 'suburbs', 'buyersuburbs', 'requirementsuburbs', 'suburbsofinterest', 'searchsuburbs'], 'most' => ['pricemax', 'maxprice', 'priceto', 'budget', 'maximumprice', 'buyerpricemax'], 'beds' => ['minbeds', 'bedsmin', 'bedrooms', 'beds', 'minbedrooms'],
    ];

    /** In the words that a person reads. */
    public const WORDS = ['email' => 'Email', 'phone' => 'Phone', 'tags' => 'Tags', 'birthday' => 'Birthday', 'bought_on' => 'Bought or settled on', 'sold_on' => 'Sold on', 'appraised_on' => 'Appraisal', 'lease_from' => 'Lease from', 'lease_until' => 'Lease until', 'last_on' => 'Last contact', 'suburb' => 'Suburb', 'agree' => 'Yes or no to emails', 'wish' => 'What a buyer looks for', 'agent' => 'Agent'];

    /** @return array{people: list<array<string, mixed>>, skipped: int, has: array<string, int>} */
    public static function read(string $bytes): array
    {
        $text = self::words($bytes);
        $people = [];
        $skipped = 0;
        $has = array_fill_keys(array_keys(self::WORDS), 0);

        foreach (stripos($text, 'BEGIN:VCARD') !== false ? self::cards($text) : self::table($text) as $row) {
            $one = self::person($row);

            if ($one === null) {
                $skipped++;

                continue;
            }

            count($people) < self::MOST || throw new RuntimeException('This file has more than '.number_format(self::MOST).' people. Please split it in two.');
            $people[] = $one;

            foreach ($has as $key => $count) {
                ($one[$key] ?? null) === null || $one[$key] === [] || $has[$key] = $count + 1;
            }
        }

        return $people === [] ? throw new RuntimeException('We found nobody with a name and an email or phone in this file. In your CRM, export contacts as CSV and try again.') : ['people' => $people, 'skipped' => $skipped, 'has' => $has];
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, mixed>|null
     */
    private static function person(array $row): ?array
    {
        $clean = fn (string $key, int $most): ?string => ($text = mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $row[$key] ?? '')), 0, $most)) === '' ? null : $text;
        // Several in one field: the first counts.
        $first = fn (string $key): string => trim(preg_split('/:::|;|\|/', $row[$key] ?? '')[0] ?? '');
        $email = Contact::mail($first('email'));
        $phone = (string) preg_replace('/[^0-9+() -]/', '', $first('phone'));
        $phone = Contact::key($phone) === null ? null : mb_substr(trim($phone), 0, 40);
        $company = $clean('company', 120);
        $name = $clean('name', 120) ?? (mb_substr(trim(($clean('first', 60) ?? '').' '.($clean('last', 60) ?? '')), 0, 120) ?: null) ?? $company ?? ($email === null ? null : Str::before($email, '@'));

        // "Wright, Maya" is Maya Wright.
        if ($name !== null && preg_match('/^([\p{L}\'’ -]+), ([\p{L}\'’ -]+)$/u', $name, $part) === 1) {
            $name = "{$part[2]} {$part[1]}";
        }

        if ($name === null || ($email === null && $phone === null)) {
            return null;
        }

        $list = fn (string $key): array => array_values(array_filter(array_map(trim(...), preg_split('/[;,|\n]|:::/', $row[$key] ?? '') ?: [])));
        $number = fn (string $key): ?int => ($digits = (int) preg_replace('/\D/', '', Str::before($row[$key] ?? '', '.'))) > 0 ? $digits : null;
        $wish = array_filter(['suburbs' => array_slice(array_map(fn (string $one): string => Str::title(Str::lower(trim((string) preg_replace('/\b(VIC|NSW|QLD|SA|WA|TAS|NT|ACT)?\s*\d{4}\b/i', '', $one)))), $list('suburbs')), 0, 20), 'most' => $number('most'), 'beds' => ($beds = $number('beds')) !== null && $beds <= 10 ? $beds : null], fn (mixed $one): bool => $one !== null && $one !== []);
        $note = mb_substr(trim((string) preg_replace('/[^\P{C}\n]+/u', '', $row['note'] ?? '')), 0, 2000);
        $state = Str::upper((string) $clean('state', 30));
        $state = ['VICTORIA' => 'VIC', 'NEW SOUTH WALES' => 'NSW', 'QUEENSLAND' => 'QLD', 'SOUTH AUSTRALIA' => 'SA', 'WESTERN AUSTRALIA' => 'WA', 'TASMANIA' => 'TAS', 'NORTHERN TERRITORY' => 'NT', 'AUSTRALIAN CAPITAL TERRITORY' => 'ACT'][$state] ?? $state;
        $day = self::day($row['birthday'] ?? '', false);

        return [
            'name' => $name, 'email' => $email, 'phone' => $phone, 'company' => $company === $name ? null : $company, 'note' => $note === '' ? null : $note,
            'address' => $clean('address', 160), 'suburb' => ($suburb = $clean('suburb', 80)) === null ? null : Str::title(Str::lower($suburb)), 'state' => in_array($state, ['VIC', 'NSW', 'QLD', 'SA', 'WA', 'TAS', 'NT', 'ACT'], true) ? $state : null, 'postcode' => preg_match('/^\d{4}$/', (string) $clean('postcode', 4)) === 1 ? $clean('postcode', 4) : null,
            'tags' => $list('tags'), 'birthday' => $day?->format('md'), 'bought_on' => self::day($row['bought_on'] ?? '')?->toDateString(), 'sold_on' => self::day($row['sold_on'] ?? '')?->toDateString(), 'appraised_on' => self::day($row['appraised_on'] ?? '')?->toDateString(), 'last_on' => self::day($row['last_on'] ?? '')?->toDateString(),
            'lease_from' => self::day($row['lease_from'] ?? '')?->toDateString(), 'lease_until' => self::day($row['lease_until'] ?? '')?->toDateString(),
            'agent' => $clean('agent', 120), 'external_id' => $clean('external_id', 80), 'wish' => $wish === [] ? null : $wish,
            'agree' => match (true) {
                self::yes($row['out'] ?? '') === true, self::yes($row['in'] ?? '') === false => 'no', self::yes($row['in'] ?? '') === true => 'yes', default => null,
            },
        ];
    }

    private static function yes(string $said): ?bool
    {
        return match (true) {
            preg_match('/^(y|yes|true|1|on|x|opted in|opt in|in|subscribed)$/i', trim($said)) === 1 => true, preg_match('/^(n|no|false|0|off|opted out|opt out|out|unsubscribed)$/i', trim($said)) === 1 => false,
            // A date of when someone said it.
            preg_match('/\d{4}/', $said) === 1 => true, default => null,
        };
    }

    /** Australian order: 3/4/2021 is the third of April. A birthday may come without a year. */
    public static function day(string $said, bool $needsYear = true): ?CarbonImmutable
    {
        $said = trim((string) preg_replace('/[T ]\d{1,2}:\d{2}.*$/', '', trim($said)));

        try {
            $day = match (true) {
                preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $said, $part) === 1 => [(int) $part[1], (int) $part[2], (int) $part[3]], preg_match('/^(\d{4})(\d{2})(\d{2})$/', $said, $part) === 1 => [(int) $part[1], (int) $part[2], (int) $part[3]],
                preg_match('#^(\d{1,2})[/.-](\d{1,2})[/.-](\d{4}|\d{2})$#', $said, $part) === 1 => [strlen($part[3]) === 2 ? ((int) $part[3] > (int) date('y') + 1 ? 1900 : 2000) + (int) $part[3] : (int) $part[3], (int) $part[2], (int) $part[1]],
                ! $needsYear && preg_match('#^(\d{1,2})[/.-](\d{1,2})$#', $said, $part) === 1 => [2000, (int) $part[2], (int) $part[1]], ! $needsYear && preg_match('/^--(\d{2})-?(\d{2})$/', $said, $part) === 1 => [2000, (int) $part[1], (int) $part[2]],
                preg_match('/^\d{1,2}(?:st|nd|rd|th)?[ -][A-Za-z]{3,9}[ -,]+\d{4}$/', $said) === 1, preg_match('/^[A-Za-z]{3,9} \d{1,2},? \d{4}$/', $said) === 1 => [($date = CarbonImmutable::parse($said))->year, $date->month, $date->day],
                ! $needsYear && preg_match('/^\d{1,2}[ -][A-Za-z]{3,9}$/', $said) === 1 => [2000, ($date = CarbonImmutable::parse("{$said} 2000"))->month, $date->day], default => null,
            };
        } catch (Throwable) {
            return null;
        }

        return $day === null || ! checkdate($day[1], $day[2], $day[0]) || $day[0] < 1900 || ($needsYear && $day[0] > (int) date('Y') + 6) ? null : CarbonImmutable::create($day[0], $day[1], $day[2]);
    }

    /**
     * @param  list<string>  $head
     * @param  list<string>  $known
     * @return list<int>
     */
    private static function places(array $head, array $known): array
    {
        $found = [];

        foreach ($known as $one) {
            $place = array_search($one, $head, true);
            $place === false || $found[] = (int) $place;
        }

        return $found;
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
        $at = array_map(fn (array $known): array => self::places($head, $known), self::NAMES);

        if (($at['name'] === [] && $at['first'] === [] && $at['last'] === []) || ($at['email'] === [] && $at['phone'] === [])) {
            throw new RuntimeException('The first row must name the columns, such as Name, Email and Mobile. We did not find these. In your CRM, export contacts as CSV.');
        }

        while (($line = fgetcsv($in, null, $mark, escape: '')) !== false) {
            if ($line !== [null]) {
                yield array_map(fn (array $places): string => (string) (array_find(array_map(fn (int $place): string => (string) ($line[$place] ?? ''), $places), fn (string $one): bool => trim($one) !== '') ?? ''), $at);
            }
        }

        fclose($in);
    }

    /** @return iterable<array<string, string>> vCard, which some CRMs write */
    private static function cards(string $text): iterable
    {
        // A long line goes on in the next one, after a space.
        $text = (string) preg_replace(['/=\n/', '/\n[ \t]/'], '', str_replace("\r\n", "\n", $text));
        $row = [];

        foreach (explode("\n", $text) as $line) {
            $line = trim($line);

            if (Str::upper($line) === 'BEGIN:VCARD') {
                $row = [];
            } elseif (Str::upper($line) === 'END:VCARD') {
                yield $row;
            } elseif (preg_match('/^(?:[\w-]+\.)?([A-Za-z-]+)((?:;[^:]*)?):(.*)$/s', $line, $part) === 1) {
                $value = trim(str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], stripos($part[2], 'QUOTED-PRINTABLE') !== false ? quoted_printable_decode($part[3]) : $part[3]));
                $key = ['FN' => 'name', 'EMAIL' => 'email', 'TEL' => 'phone', 'ORG' => 'company', 'NOTE' => 'note', 'BDAY' => 'birthday', 'CATEGORIES' => 'tags'][Str::upper($part[1])] ?? null;
                $isMobile = $key === 'phone' && preg_match('/CELL|IPHONE|MOBILE/i', $part[2]) === 1;
                $key === null || (isset($row[$key]) && ! $isMobile) || $row[$key] = (string) preg_replace('/^tel:/i', '', $value);
            }
        }
    }

    /** Files come in several alphabets: Windows programs often write the old one, and Excel sometimes UTF-16. */
    private static function words(string $bytes): string
    {
        $text = (string) match (true) {
            str_starts_with($bytes, "\xEF\xBB\xBF") => substr($bytes, 3), str_starts_with($bytes, "\xFF\xFE") => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE'), str_starts_with($bytes, "\xFE\xFF") => mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16BE'),
            mb_check_encoding($bytes, 'UTF-8') => $bytes, default => mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252'),
        };

        return str_contains($text, "\0") ? throw new RuntimeException('This is not a CSV file. In your CRM, or in Excel with Save as, choose CSV.') : $text;
    }
}
