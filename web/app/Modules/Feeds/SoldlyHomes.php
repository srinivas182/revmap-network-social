<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\Listings\Contracts\Kind;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use RuntimeException;

/** Reads homes the way Soldly's own API writes them, and says them in our words. The rest of the path is the same as for every CRM. */
final class SoldlyHomes
{
    private const STATUSES = ['active' => 'active', 'under_offer' => 'under_offer', 'sold' => 'sold', 'leased' => 'let', 'off_market' => 'off_market', 'withdrawn' => 'withdrawn', 'archived' => 'withdrawn', 'draft' => 'off_market', 'pending_approval' => 'off_market'];

    private const TYPES = [
        'house' => 'House', 'unit' => 'Unit', 'apartment' => 'Apartment', 'townhouse' => 'Townhouse', 'villa' => 'Villa', 'duplex_semi_detached' => 'Duplex', 'terrace' => 'Terrace', 'studio' => 'Studio', 'flat' => 'Flat', 'acreage_semi_rural' => 'Acreage', 'block_of_units' => 'Block of units', 'retirement' => 'Retirement',
        'serviced_apartment' => 'Serviced apartment', 'residential_land' => 'Residential land', 'rural_land' => 'Lifestyle', 'farm' => 'Mixed farming', 'cropping' => 'Cropping', 'dairy' => 'Dairy', 'livestock' => 'Livestock', 'horticulture' => 'Horticulture', 'retail' => 'Retail', 'office' => 'Offices', 'industrial_warehouse' => 'Industrial / Warehouse',
        'hotel_leisure' => 'Hotel / Leisure', 'medical_consulting' => 'Medical / Consulting', 'showroom' => 'Showrooms / Bulky goods',
    ];

    /** Only where our own word is another one. */
    private const FEATURES = ['built_in_wardrobes' => 'Built-in robes', 'open_fireplace' => 'Fireplace', 'alarm_system' => 'Alarm system', 'swimming_pool' => 'Pool', 'spa' => 'Outdoor spa', 'outdoor_entertaining' => 'Outdoor entertaining', 'fully_fenced' => 'Fenced yard'];

    /** @return list<array{code: string, external_id: string, modified_at: CarbonImmutable, payload: array<string, mixed>}> */
    public function read(string $json, string $code): array
    {
        $homes = json_decode($json, true);

        if (! is_array($homes)) {
            throw new RuntimeException('Soldly sent something we could not read.');
        }

        $found = [];

        foreach ($homes as $home) {
            // Private sellers come to SRE through Soldly's own account, never through an agency.
            if (! is_array($home) || ! is_string($home['id'] ?? null) || ($home['private_sale'] ?? false) === true) {
                continue;
            }

            $payload = $this->home($home);
            $found[] = ['code' => $code, 'external_id' => mb_substr($home['id'], 0, 100), 'modified_at' => $this->time($home['updated_at'] ?? null) ?? CarbonImmutable::now(), 'payload' => [...$payload, 'hash' => hash('sha256', (string) json_encode($payload))]];
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $home
     * @return array{fields: array<string, mixed>, media: list<array{kind: string, url: string, version: string}>|null, visits: list<array{0: string, 1: string}>|null, questions: list<array{kind: string, key: string, asked: string}>}
     */
    private function home(array $home): array
    {
        $word = (string) ($home['status'] ?? '');
        $status = self::STATUSES[$word] ?? null;
        $questions = $status === null ? [['kind' => 'status', 'key' => $word, 'asked' => $word]] : [];

        // Off the market, Soldly gives only the status. The rest stays as it was.
        if (! is_array($home['address'] ?? null)) {
            return ['fields' => array_filter(['status' => $status]), 'media' => null, 'visits' => null, 'questions' => $questions];
        }

        $kind = Kind::tryFrom((string) ($home['category'] ?? '')) ?? (($home['category'] ?? '') === 'holiday_rental' ? Kind::Holiday : Kind::Residential);
        $type = self::TYPES[$home['property_type'] ?? ''] ?? null;

        if ($type === null || ! in_array($type, $kind->categories(), true)) {
            $sent = (string) ($home['property_type_label'] ?? $home['property_type'] ?? '');
            in_array($home['property_type'] ?? null, [null, '', 'other', 'business'], true) || $questions[] = ['kind' => 'type', 'key' => "{$kind->value}:{$home['property_type']}", 'asked' => $sent];
            $type = 'Other';
        }

        [$address, $price] = [$home['address'], (array) ($home['price'] ?? [])];
        $fields = [
            'status' => $status, 'kind' => $kind->value, 'is_rental' => ($home['listing_type'] ?? 'sale') === 'rental', 'category' => $type,
            'unit' => $this->short($address['unit_number'] ?? null, 20), 'street_number' => $this->short($address['street_number'] ?? null, 30), 'street' => $this->short($address['street_name'] ?? null, 120), 'suburb' => $this->short($address['suburb'] ?? null, 80), 'state' => $this->short($address['state'] ?? null, 3), 'postcode' => $this->short($address['postcode'] ?? null, 4),
            'show_address' => ($address['street_shown'] ?? true) !== false,
            // A hidden price is not in the data at all. The words still are.
            'price' => $this->number($price['from'] ?? null), 'price_text' => $this->short($price['display'] ?? null, 80), 'show_price' => isset($price['from']) || isset($price['rent_per_week']), 'rent_week' => $this->number($price['rent_per_week'] ?? null), 'auction_at' => $this->time($price['auction_at'] ?? null)?->toIso8601String(),
            'beds' => $this->number($home['bedrooms'] ?? null), 'baths' => $this->number($home['bathrooms'] ?? null), 'cars' => $this->number($home['car_spaces'] ?? null), 'land_m2' => $this->area($home['land_area'] ?? null), 'building_m2' => $this->area($home['building_area'] ?? null),
            'features' => $this->features($home['features'] ?? []), 'headline' => $this->short($home['headline'] ?? null, 150), 'description' => $this->words($home['description'] ?? null), 'video_url' => $this->link($home['video_url'] ?? null), 'tour_url' => $this->link($home['virtual_tour_url'] ?? null),
            'crm_agent' => $this->agent($home['agents'][0] ?? null),
        ];

        if ($status === 'sold' || $status === 'let') {
            $fields += ['sold_price' => $this->number($price['sold_price'] ?? null), 'show_sold_price' => isset($price['sold_price']), 'sold_on' => $this->time($price['sold_at'] ?? null)?->toDateString()];
        }

        $empty = ['price', 'price_text', 'rent_week', 'auction_at', 'unit', 'video_url', 'street', 'street_number'];

        return ['fields' => array_filter($fields, fn (mixed $value, string $key): bool => $value !== null || in_array($key, $empty, true), ARRAY_FILTER_USE_BOTH), 'media' => $this->media($home), 'visits' => $this->visits($home['inspections'] ?? null), 'questions' => $questions];
    }

    /**
     * @param  array<string, mixed>  $home
     * @return list<array{kind: string, url: string, version: string}>
     */
    private function media(array $home): array
    {
        $found = [];

        foreach (['photos' => 'photo', 'floor_plans' => 'floorplan'] as $list => $kind) {
            foreach ((array) ($home[$list] ?? []) as $one) {
                $url = $this->link($one['url'] ?? null, 1000);
                $url === null || ($one['pdf'] ?? false) === true || $found[] = ['kind' => $kind, 'url' => $url, 'version' => ''];
            }
        }

        return $found;
    }

    /** @return list<array{0: string, 1: string}>|null */
    private function visits(mixed $list): ?array
    {
        if (! is_array($list)) {
            return null;
        }

        $found = [];

        foreach ($list as $one) {
            [$start, $end] = [$this->time($one['starts_at'] ?? null), $this->time($one['ends_at'] ?? null)];

            // A private visit is between two people, and never goes on a page.
            if (($one['type'] ?? '') === 'open_home' && ($one['cancelled'] ?? false) !== true && $start !== null && $end !== null && $end->gt($start)) {
                $found[$start->toIso8601String()] = [$start->toIso8601String(), $end->toIso8601String()];
            }
        }

        return array_values($found);
    }

    /** @return array<string, string>|null */
    private function agent(mixed $agent): ?array
    {
        $name = is_array($agent) ? $this->short($agent['name'] ?? null, 80) : null;

        return $name === null ? null : array_filter(['name' => $name, 'email' => $this->short($agent['email'] ?? null, 150), 'phone' => $this->short($agent['phone'] ?? null, 30)]);
    }

    /** @return list<string> */
    private function features(mixed $keys): array
    {
        $names = array_map(fn (mixed $key): string => self::FEATURES[(string) $key] ?? Str::ucfirst(str_replace('_', ' ', (string) $key)), array_filter((array) $keys, is_string(...)));

        return array_slice(array_values(array_unique($names)), 0, 60);
    }

    private function area(mixed $size): ?int
    {
        $value = is_array($size) && is_numeric($size['value'] ?? null) ? (float) $size['value'] : 0.0;

        return $value <= 0 ? null : (int) round($value * match (Str::lower((string) ($size['unit'] ?? 'm2'))) {
            'hectare', 'hectares', 'ha' => 10_000, 'acre', 'acres' => 4046.856, 'square', 'squares' => 9.290304, default => 1,
        });
    }

    private function words(mixed $text): ?string
    {
        $words = trim(html_entity_decode(strip_tags((string) preg_replace('/<(br|\/p)\s*\/?>/i', "\n", is_string($text) ? $text : '')), ENT_QUOTES, 'UTF-8'));

        return $words === '' ? null : $words;
    }

    private function link(mixed $value, int $most = 500): ?string
    {
        return is_string($value) && strlen($value) <= $most && filter_var($value, FILTER_VALIDATE_URL) !== false && preg_match('#^https?://#i', $value) === 1 ? $value : null;
    }

    private function short(mixed $value, int $most): ?string
    {
        $text = is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';

        return $text === '' ? null : mb_substr($text, 0, $most);
    }

    private function number(mixed $value): ?int
    {
        return is_numeric($value) ? (int) round((float) $value) : null;
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? rescue(fn (): CarbonImmutable => CarbonImmutable::parse($value), report: false) : null;
    }
}
