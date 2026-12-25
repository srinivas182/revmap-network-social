<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Modules\Listings\Contracts\Kind;
use App\Platform\Roles\Role;
use Illuminate\Support\Str;
use stdClass;

/** The words of the old website, in ours. */
final class Translate
{
    private const KINDS = ['commercial' => Kind::Commercial, 'business' => Kind::Business, 'rural' => Kind::Rural, 'farm' => Kind::Rural, 'land' => Kind::Land, 'holiday' => Kind::Holiday];

    private const STATES = ['victoria' => 'VIC', 'new south wales' => 'NSW', 'queensland' => 'QLD', 'western australia' => 'WA', 'south australia' => 'SA', 'tasmania' => 'TAS', 'australian capital territory' => 'ACT', 'northern territory' => 'NT'];

    /** Null for the team of the old website: they get access to Admin by hand. */
    public static function role(stdClass $one): ?Role
    {
        $name = Str::lower((string) $one->role);
        $is = fn (string ...$words): bool => Str::contains($name, $words);

        return match (true) {
            $is('admin', 'super') => null,
            $one->is_agency_owner || $is('agency') && $one->is_agency => Role::Agency,
            $one->agent_type === 'buyer' && $is('agent'), $is('buyers agent', "buyer's agent", 'buyer agent') => Role::BuyersAgent,
            $one->agent_type === 'property_manager' && $is('agent'), $is('property manager') => Role::PropertyManager,
            $is('agency') => Role::Agency,
            $is('agent') => Role::Agent,
            $is('staff') => Role::Staff,
            $is('seller', 'vendor', 'landlord', 'owner') => Role::Seller,
            $is('community', 'group', 'charity', 'school') => Role::Community,
            $is('advertis', 'business') => Role::Advertiser,
            $is('social', 'promoter', 'affiliate') => Role::Socialiser,
            default => Role::Buyer,
        };
    }

    /**
     * @return array{fields: array<string, mixed>, notes: list<string>}
     */
    public static function home(stdClass $one): array
    {
        $rental = Str::contains(Str::lower("{$one->purpose} {$one->property_for} {$one->visibility}"), ['rent', 'lease']);
        $kind = collect(self::KINDS)->first(fn (Kind $kind, string $word): bool => Str::contains(Str::lower((string) $one->kind), $word)) ?? Kind::Residential;
        $category = collect($kind->categories())->first(fn (string $one2): bool => Str::lower($one2) === Str::lower(trim((string) $one->type)));
        $state = Str::lower(trim((string) $one->state));
        $state = self::STATES[$state] ?? (in_array(Str::upper($state), self::STATES, true) ? Str::upper($state) : null);
        $postcode = preg_match('/^\d{3,4}$/', trim((string) $one->postcode)) === 1 ? str_pad(trim((string) $one->postcode), 4, '0', STR_PAD_LEFT) : null;
        $sold = $one->status === 'Sold';
        $notes = [];

        // The old database cut these after 20 letters without a word.
        foreach (['street_name' => 'street', 'suburb' => 'suburb'] as $old => $words) {
            mb_strlen((string) $one->{$old}) === 20 && $notes[] = "Check the {$words}. The old website may have cut it off.";
        }

        $category === null && $notes[] = 'Choose what type of property it is.';
        $fields = array_filter([
            'kind' => $kind->value, 'is_rental' => $rental, 'category' => $category, 'unit' => self::text($one->unit, 20), 'street_number' => self::text($one->street_number, 30), 'street' => self::text($one->street_name, 120), 'suburb' => self::text($one->suburb, 80), 'state' => $state, 'postcode' => $postcode,
            'price' => $rental ? null : self::number($one->price), 'price_text' => self::text($one->price_range, 80), 'rent_week' => $rental ? self::number($one->weekly_rent_price ?: $one->price) : null, 'bond' => $rental ? self::number($one->bond_deposit) : null,
            'beds' => self::number($one->total_bedroom, 99), 'baths' => self::number($one->total_bathroom, 99), 'cars' => self::number($one->total_garage, 99), 'land_m2' => self::area($one->total_land_area, $one->land_area_unit),
            'headline' => self::text($one->title, 150), 'description' => self::text(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", (string) $one->description)), ENT_QUOTES | ENT_HTML5), 20000),
            'sold_price' => $sold ? self::number($one->sale_price) : null, 'sold_on' => $sold ? $one->sold_date : null,
        ], fn (mixed $value): bool => $value !== null);

        return ['fields' => [...$fields, 'show_address' => ! in_array(Str::lower((string) $one->addr_display), ['no', '0', 'hide'], true), ...(isset($fields['price']) ? ['show_price' => ! in_array(Str::lower((string) $one->price_display), ['no', '0', 'hide'], true)] : []), ...(isset($fields['sold_price']) ? ['show_sold_price' => (bool) $one->display_sale_price] : [])], 'notes' => $notes];
    }

    public static function abn(mixed $typed): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $typed);

        return strlen((string) $digits) === 11 ? $digits : null;
    }

    private static function text(mixed $value, int $most): ?string
    {
        $clean = trim((string) $value);

        return $clean === '' ? null : mb_substr($clean, 0, $most);
    }

    /** "$650,000" is a number. "Contact agent" and "600k - 650k" are not, and we never guess. */
    private static function number(mixed $value, int $most = 999_999_999): ?int
    {
        $clean = str_replace(['$', ',', ' '], '', (string) $value);

        return is_numeric($clean) && (float) $clean > 0 && (float) $clean <= $most ? (int) round((float) $clean) : null;
    }

    private static function area(mixed $value, mixed $unit): ?int
    {
        $clean = str_replace([',', ' '], '', (string) $value);
        $times = match (true) {
            Str::contains(Str::lower((string) $unit), ['ha', 'hectare']) => 10_000, Str::contains(Str::lower((string) $unit), 'acre') => 4046.86, default => 1
        };

        return is_numeric($clean) && (float) $clean > 0 ? (int) round((float) $clean * $times) : null;
    }
}
