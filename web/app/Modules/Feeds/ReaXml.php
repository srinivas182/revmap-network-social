<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Listings\Contracts\Kind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;
use SimpleXMLElement;

/**
 * Reads ReaXML, the format almost every Australian CRM sends, and says it in our
 * words. A tag that is missing means "no change", because CRMs send short
 * updates when a home is sold or withdrawn.
 */
final class ReaXml
{
    private const KINDS = [
        'residential' => [Kind::Residential, false], 'rental' => [Kind::Residential, true], 'land' => [Kind::Land, false], 'rural' => [Kind::Rural, false],
        'commercial' => [Kind::Commercial, false], 'commercialLand' => [Kind::Commercial, false], 'business' => [Kind::Business, false], 'holidayRental' => [Kind::Holiday, true],
    ];

    private const STATUSES = ['current' => 'active', 'withdrawn' => 'withdrawn', 'offmarket' => 'off_market', 'sold' => 'sold', 'leased' => 'let', 'deleted' => 'withdrawn', 'underoffer' => 'under_offer', 'under_offer' => 'under_offer'];

    /** What CRMs write => what we show. Compared without spaces, marks or capitals. */
    private const CATEGORIES = [
        'duplexsemidetached' => 'Duplex', 'acreagesemirural' => 'Acreage', 'blockofunits' => 'Block of units', 'servicedapartment' => 'Serviced apartment', 'warehouse' => 'Warehouse conversion',
        'office' => 'Offices', 'industrial' => 'Industrial / Warehouse', 'landdevelopment' => 'Land / Development', 'commercialfarming' => 'Commercial farming', 'residential' => 'Residential land', 'commercial' => 'Commercial land', 'mixedfarming' => 'Mixed farming', 'alpine' => 'House', 'house' => 'House',
    ];

    private const FEATURES = [
        'airConditioning' => 'Air conditioning', 'alarmSystem' => 'Alarm system', 'balcony' => 'Balcony', 'builtInRobes' => 'Built-in robes', 'courtyard' => 'Courtyard', 'deck' => 'Deck', 'dishwasher' => 'Dishwasher', 'ductedCooling' => 'Ducted cooling', 'ductedHeating' => 'Ducted heating',
        'evaporativeCooling' => 'Evaporative cooling', 'floorboards' => 'Floorboards', 'fullyFenced' => 'Fenced yard', 'gasHeating' => 'Gas heating', 'gym' => 'Gym', 'insideSpa' => 'Indoor spa', 'intercom' => 'Intercom', 'openFirePlace' => 'Fireplace', 'outdoorEnt' => 'Outdoor entertaining', 'outsideSpa' => 'Outdoor spa', 'petFriendly' => 'Pets allowed',
        'poolInGround' => 'Pool', 'poolAboveGround' => 'Pool', 'reverseCycleAirCon' => 'Reverse cycle air conditioning', 'rumpusRoom' => 'Rumpus room', 'secureParking' => 'Secure parking', 'shed' => 'Shed', 'solarPanels' => 'Solar panels', 'study' => 'Study', 'tennisCourt' => 'Tennis court', 'vacuumSystem' => 'Vacuum system', 'waterTank' => 'Water tank', 'workshop' => 'Workshop', 'furnished' => 'Furnished',
    ];

    /** @return list<array{code: string, external_id: string, modified_at: CarbonImmutable, payload: array<string, mixed>}> */
    public function read(string $xml): array
    {
        $found = [];

        foreach ($this->open($xml)->children() as $name => $node) {
            if (! isset(self::KINDS[$name])) {
                continue;
            }

            $code = $this->text($node->agentID);
            $id = $this->text($node->uniqueID);

            if ($code === null || $id === null) {
                throw new RuntimeException("A {$name} listing has no agentID or uniqueID.");
            }

            $payload = $this->listing($name, $node);
            $found[] = [
                'code' => mb_substr($code, 0, 60), 'external_id' => mb_substr($id, 0, 100), 'modified_at' => $this->time((string) $node['modTime']) ?? CarbonImmutable::now(),
                'payload' => [...$payload, 'hash' => hash('sha256', (string) json_encode($payload))],
            ];
        }

        if ($found === []) {
            throw new RuntimeException('No listings were found in this file.');
        }

        return $found;
    }

    private function open(string $xml): SimpleXMLElement
    {
        // Old Windows letters, control marks and web-only names such as &nbsp; stop a strict reader.
        if (! mb_check_encoding($xml, 'UTF-8')) {
            $xml = mb_convert_encoding($xml, 'UTF-8', 'Windows-1252');
        }

        // The letters are ours from here. A file that names others, such as UTF-7, could hide its own definitions in them.
        $xml = (string) preg_replace('/(<\?xml[^>]*encoding=)["\'][^"\']+["\']/i', '$1"UTF-8"', $xml);

        $xml = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $xml);
        $xml = (string) preg_replace_callback('/&(?!(?:amp|lt|gt|quot|apos);)([a-z][a-z0-9]{1,15});/i', fn (array $match): string => htmlspecialchars(html_entity_decode($match[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'), ENT_XML1), $xml);
        // Nothing in a listing needs its own definitions, so none are read.
        $xml = (string) preg_replace('/<!DOCTYPE[^>\[]*(\[.*?\])?\s*>/is', '', $xml);

        $before = libxml_use_internal_errors(true);
        $node = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        $problem = libxml_get_last_error();
        libxml_clear_errors();
        libxml_use_internal_errors($before);

        return $node !== false ? $node : throw new RuntimeException('This file is not valid XML'.($problem === false ? '.' : ': '.trim($problem->message)." (line {$problem->line})"));
    }

    /** @return array{fields: array<string, mixed>, media: list<array{kind: string, url: string, version: string}>|null, visits: list<array{0: string, 1: string}>|null, questions: list<array{kind: string, key: string, asked: string}>} */
    private function listing(string $name, SimpleXMLElement $node): array
    {
        [$kind, $rental] = self::KINDS[$name];
        $questions = [];
        $fields = ['status' => $this->status($node, $questions)];

        // A short update carries only the status, so nothing else may be touched.
        $isFull = isset($node->address) || isset($node->headline) || isset($node->description);

        if ($isFull) {
            $type = Str::lower((string) $node->commercialListingType['value']);
            $fields += ['kind' => $kind->value, 'is_rental' => $rental || $type === 'lease'];
            $fields += $this->category($name, $kind, $node, $questions) + $this->address($node) + $this->money($node) + $this->rooms($node) + $this->sizes($node) + $this->words($node) + $this->agent($node) + $this->guide($node);
        }

        $fields += $this->sold($node);

        return ['fields' => array_filter($fields, fn (mixed $value, string $key): bool => $value !== null || $isFull && in_array($key, ['price', 'price_text', 'rent_week', 'auction_at', 'unit', 'video_url'], true), ARRAY_FILTER_USE_BOTH), 'media' => $this->media($node), 'visits' => $this->visits($node), 'questions' => $questions];
    }

    /** @param list<array{kind: string, key: string, asked: string}> $questions */
    private function status(SimpleXMLElement $node, array &$questions): ?string
    {
        $word = Str::lower(trim((string) $node['status']));

        if ($word !== '' && ! isset(self::STATUSES[$word])) {
            $questions[] = ['kind' => 'status', 'key' => $word, 'asked' => $word];

            return null;
        }

        $status = self::STATUSES[$word] ?? null;

        return $status === 'active' && $this->yes($node->underOffer['value'] ?? null) ? 'under_offer' : $status;
    }

    /** @param list<array{kind: string, key: string, asked: string}> $questions
     * @return array<string, mixed>
     */
    private function category(string $name, Kind $kind, SimpleXMLElement $node, array &$questions): array
    {
        $sent = trim((string) match (true) {
            $kind === Kind::Land => $node->landCategory['name'] ?? '', $kind === Kind::Rural => $node->ruralCategory['name'] ?? '', $kind === Kind::Commercial => $node->commercialCategory['name'] ?? ($name === 'commercialLand' ? 'Land/Development' : ''),
            $kind === Kind::Business => $node->businessCategory->name ?? $node->businessCategory['name'] ?? '', default => $node->category['name'] ?? '',
        });

        if ($sent === '') {
            return [];
        }

        $key = $this->squash($sent);

        foreach ($kind->categories() as $known) {
            if ($this->squash($known) === $key || $this->squash(self::CATEGORIES[$key] ?? '') === $this->squash($known)) {
                return ['category' => $known];
            }
        }

        if ($kind !== Kind::Business) {
            $questions[] = ['kind' => 'type', 'key' => "{$kind->value}:{$key}", 'asked' => $sent];
        }

        return ['category' => 'Other'];
    }

    /** @return array<string, mixed> */
    private function address(SimpleXMLElement $node): array
    {
        $address = $node->address;

        if (! isset($node->address)) {
            return [];
        }

        $state = Str::upper((string) $this->text($address->state));
        $long = ['VICTORIA' => 'VIC', 'NEW SOUTH WALES' => 'NSW', 'QUEENSLAND' => 'QLD', 'WESTERN AUSTRALIA' => 'WA', 'SOUTH AUSTRALIA' => 'SA', 'TASMANIA' => 'TAS', 'AUSTRALIAN CAPITAL TERRITORY' => 'ACT', 'NORTHERN TERRITORY' => 'NT'];

        return [
            'unit' => $this->short($address->subNumber, 20), 'street_number' => $this->short($address->streetNumber, 30), 'street' => $this->short($address->street, 120), 'suburb' => $this->short($address->suburb, 80),
            'state' => mb_substr($long[$state] ?? $state, 0, 3) ?: null, 'postcode' => preg_match('/^\d{3,4}$/', (string) $this->text($address->postcode)) === 1 ? str_pad((string) $this->text($address->postcode), 4, '0', STR_PAD_LEFT) : null,
            'show_address' => ! $this->no($address['display'] ?? null),
        ];
    }

    /** @return array<string, mixed> */
    private function money(SimpleXMLElement $node): array
    {
        $rent = null;

        foreach ($node->rent as $one) {
            $amount = $this->number($one);
            $rent = match (Str::lower((string) $one['period'])) {
                'month', 'monthly' => $amount === null ? null : (int) round($amount * 12 / 52), default => $amount
            } ?? $rent;
        }

        $fields = ['price' => $this->number($node->price), 'price_text' => $this->short($node->priceView, 80), 'show_price' => ! $this->no($node->price['display'] ?? null), 'rent_week' => $rent, 'bond' => $this->number($node->bond), 'available_on' => $this->time((string) $node->dateAvailable)?->toDateString()];

        if (isset($node->commercialRent)) {
            $fields['rent_week'] = ($year = $this->number($node->commercialRent)) === null ? null : (int) round($year / 52);
        }

        $auction = $this->time((string) ($node->auction['date'] ?? $node->auctionDate ?? ''), $this->zone($node));

        return [...$fields, 'auction_at' => $auction?->toIso8601String(), 'authority' => $this->short($node->authority['value'] ?? $node->commercialAuthority['value'] ?? null, 20)];
    }

    /** @return array<string, mixed> */
    private function rooms(SimpleXMLElement $node): array
    {
        $rooms = $node->features;

        if (! isset($node->features)) {
            return [];
        }

        $cars = array_filter([$this->number($rooms->garages), $this->number($rooms->carports), $this->number($rooms->openSpaces)], fn (?int $one): bool => $one !== null);
        $features = [];

        foreach ([$rooms, $rooms->allowances ?? null, $node->allowances, $node->ecoFriendly] as $group) {
            foreach (self::FEATURES as $tag => $label) {
                $value = $group === null ? null : $this->text($group->{$tag});

                if ($value !== null && ! $this->no($value) && $value !== '0') {
                    $features[] = $label;
                }
            }
        }

        foreach (preg_split('/[,;\n]+/', (string) $this->text($rooms->otherFeatures)) ?: [] as $other) {
            $other = trim($other);

            if ($other !== '' && mb_strlen($other) <= 60) {
                $features[] = Str::ucfirst($other);
            }
        }

        return ['beds' => $this->number($rooms->bedrooms), 'baths' => $this->number($rooms->bathrooms), 'cars' => $cars === [] ? null : min(99, array_sum($cars)),
            'is_new' => ($new = $this->text($node->newConstruction)) === null ? null : ! $this->no($new) && $new !== '0',
            'rooms' => array_filter(['toilets' => $this->number($rooms->toilets), 'ensuites' => $this->number($rooms->ensuite), 'living' => $this->number($rooms->livingAreas), 'garages' => $this->number($rooms->garages), 'carports' => $this->number($rooms->carports), 'open' => $this->number($rooms->openSpaces)]) ?: null, 'features' => array_slice(array_values(array_unique($features)), 0, 60)];
    }

    /** @return array<string, mixed> */
    private function sizes(SimpleXMLElement $node): array
    {
        return ['land_m2' => $this->area($node->landDetails->area ?? null), 'building_m2' => $this->area($node->buildingDetails->area ?? null)];
    }

    /** @return array<string, mixed> */
    private function words(SimpleXMLElement $node): array
    {
        $description = html_entity_decode(strip_tags((string) preg_replace('/<(br|\/p)\s*\/?>/i', "\n", (string) $this->text($node->description))), ENT_QUOTES, 'UTF-8');
        $link = fn (mixed $value): ?string => filter_var((string) $value, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', (string) $value) === 1 && strlen((string) $value) <= 500 ? (string) $value : null;

        return ['headline' => $this->short($node->headline, 150), 'description' => trim($description) === '' ? null : trim($description), 'video_url' => $link($node->videoLink['href'] ?? ''), 'tour_url' => $link($node->externalLink['href'] ?? '')];
    }

    /** @return array<string, mixed> */
    private function agent(SimpleXMLElement $node): array
    {
        $all = [];

        foreach ($node->listingAgent as $agent) {
            $name = $this->short($agent->name, 80);
            $name === null || $all[] = array_filter(['name' => $name, 'email' => $this->short($agent->email, 150), 'phone' => $this->short($agent->telephone, 30)]);
        }

        // The first one answers for the home. The others stand beside them.
        return $all === [] ? [] : ['crm_agent' => $all[0], 'with_emails' => array_slice(array_column(array_slice($all, 1), 'email'), 0, 3)];
    }

    /** @return array<string, mixed> the price guide that Victoria asks for, as a PDF */
    private function guide(SimpleXMLElement $node): array
    {
        foreach ([$node->media, $node->objects] as $group) {
            foreach ([$group->attachment, $group->document] as $files) {
                foreach ($files ?? [] as $one) {
                    $url = trim((string) $one['url']);

                    if (Str::lower((string) $one['usage']) === 'statementofinformation' && str_starts_with($url, 'http') && strlen($url) <= 1000) {
                        return ['guide_url' => $url];
                    }
                }
            }
        }

        return [];
    }

    /** @return array<string, mixed> */
    private function sold(SimpleXMLElement $node): array
    {
        $sold = $node->soldDetails;

        return isset($node->soldDetails) ? [
            'sold_price' => $this->number($sold->price ?? null) ?? $this->number($sold->soldPrice ?? null),
            'show_sold_price' => ! $this->no($sold->price['display'] ?? $sold->soldPrice['display'] ?? null),
            'sold_on' => $this->time((string) ($sold->date ?? '') ?: (string) ($sold->soldDate ?? ''))?->toDateString(),
        ] : [];
    }

    /** @return list<array{kind: string, url: string, version: string}>|null */
    private function media(SimpleXMLElement $node): ?array
    {
        $groups = [];

        foreach (['images', 'objects'] as $tag) {
            isset($node->{$tag}) && $groups[] = $node->{$tag};
        }

        if ($groups === []) {
            return null;
        }

        $found = [];

        foreach ($groups as $group) {
            foreach (['img' => 'photo', 'floorplan' => 'floorplan'] as $tag => $kind) {
                foreach ($group->{$tag} as $one) {
                    $url = trim((string) $one['url']);

                    if ($url !== '' && strlen($url) <= 1000) {
                        $found[] = ['kind' => $kind, 'url' => $url, 'version' => (string) $one['modTime'], 'id' => Str::lower((string) $one['id'])];
                    }
                }
            }
        }

        // "m" is the main photo; the rest follow a, b, c ... aa, ab.
        usort($found, fn (array $a, array $b): int => [$a['kind'] === 'floorplan', $a['id'] !== 'm', strlen($a['id']), $a['id']] <=> [$b['kind'] === 'floorplan', $b['id'] !== 'm', strlen($b['id']), $b['id']]);

        return array_map(fn (array $one): array => ['kind' => $one['kind'], 'url' => $one['url'], 'version' => $one['version']], $found);
    }

    /** @return list<array{0: string, 1: string}>|null */
    private function visits(SimpleXMLElement $node): ?array
    {
        if (! isset($node->inspectionTimes)) {
            return null;
        }

        $found = [];

        foreach ($node->inspectionTimes->inspection as $one) {
            // Such as 21-Dec-2026 11:00am to 1:00pm
            if (preg_match('/^\s*(\d{1,2}-[A-Za-z]{3}-\d{4})\s+(\d{1,2}:\d{2}\s*[ap]m)\s+to\s+(\d{1,2}:\d{2}\s*[ap]m)/i', (string) $one, $match) === 1) {
                $start = rescue(fn (): CarbonImmutable => CarbonImmutable::parse("{$match[1]} {$match[2]}", $this->zone($node))->utc(), report: false);
                $end = rescue(fn (): CarbonImmutable => CarbonImmutable::parse("{$match[1]} {$match[3]}", $this->zone($node))->utc(), report: false);

                if ($start !== null && $end !== null && $end->gt($start)) {
                    $found[$start->toIso8601String()] = [$start->toIso8601String(), $end->toIso8601String()];
                }
            }
        }

        return array_values($found);
    }

    private function zone(SimpleXMLElement $node): string
    {
        return ['QLD' => 'Australia/Brisbane', 'WA' => 'Australia/Perth', 'SA' => 'Australia/Adelaide', 'NT' => 'Australia/Darwin', 'TAS' => 'Australia/Hobart', 'NSW' => 'Australia/Sydney', 'ACT' => 'Australia/Sydney'][Str::upper((string) $this->text($node->address->state ?? null))] ?? 'Australia/Melbourne';
    }

    private function time(string $value, string $zone = 'Australia/Melbourne'): ?CarbonImmutable
    {
        $value = trim($value);

        // 2026-12-21, 2026-12-21-10:30, 2026-12-21-10:30:00, 20261221-103000 and 2026-12-21T10:30:00
        if (preg_match('/^(\d{4})-?(\d{2})-?(\d{2})(?:[-T ](\d{2}):?(\d{2}):?(\d{2})?)?/', $value, $part) !== 1 || ! checkdate((int) $part[2], (int) $part[3], (int) $part[1])) {
            return null;
        }

        return CarbonImmutable::create((int) $part[1], (int) $part[2], (int) $part[3], (int) ($part[4] ?? 0), (int) ($part[5] ?? 0), (int) ($part[6] ?? 0), $zone)?->utc();
    }

    private function area(?SimpleXMLElement $node): ?int
    {
        $size = $node === null ? null : (float) preg_replace('/[^\d.]/', '', (string) $node);

        return $size === null || $size <= 0 ? null : (int) round($size * match ($this->squash((string) $node['unit'])) {
            'hectare', 'hectares', 'ha' => 10_000, 'acre', 'acres' => 4046.856, 'square', 'squares' => 9.290304, default => 1,
        });
    }

    private function number(?SimpleXMLElement $node): ?int
    {
        $value = $node === null ? '' : (string) preg_replace('/[^\d.]/', '', (string) $node);

        return is_numeric($value) ? (int) round((float) $value) : null;
    }

    private function short(?SimpleXMLElement $node, int $most): ?string
    {
        $text = $this->text($node);

        return $text === null ? null : mb_substr((string) preg_replace('/\s+/u', ' ', $text), 0, $most);
    }

    private function text(?SimpleXMLElement $node): ?string
    {
        $value = $node === null ? '' : trim((string) $node);

        return $value === '' ? null : $value;
    }

    private function yes(mixed $value): bool
    {
        return in_array(Str::lower(trim((string) $value)), ['yes', '1', 'true'], true);
    }

    private function no(mixed $value): bool
    {
        return in_array(Str::lower(trim((string) $value)), ['no', '0', 'false'], true);
    }

    private function squash(string $value): string
    {
        return (string) preg_replace('/[^a-z0-9]/', '', Str::lower($value));
    }
}
