<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/** How a home is let or sold: the lease, the yearly rent of a shop or an office, and the way of selling. */
final class Terms
{
    /** The names that agents and their CRMs know. */
    public const AUTHORITIES = ['auction' => 'Auction', 'exclusive' => 'Exclusive', 'multilist' => 'Multi list', 'conjunctional' => 'Conjunctional', 'open' => 'Open', 'sale' => 'Sale by negotiation', 'setsale' => 'Set sale date'];

    public const LEASES = ['6' => '6 months', '12' => '12 months', '24' => '24 months', '36' => '36 months', 'other' => 'Another length'];

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        $money = ['nullable', 'integer', 'min:1', 'max:1000000000'];

        return [
            'authority' => ['sometimes', 'nullable', Rule::in(array_keys(self::AUTHORITIES))], 'auction_on' => ['nullable', 'required_if:authority,auction', 'date_format:Y-m-d\TH:i'],
            'terms' => ['sometimes', 'nullable', 'array:show,lease,lease_words,rent_year,psm_from,psm_to,outgoings,lease_term,lease_ends,second_type,auction_place'],
            'terms.show' => ['nullable', Rule::in(['week', 'month'])], 'terms.lease' => ['nullable', Rule::in(array_map(strval(...), array_keys(self::LEASES)))], 'terms.lease_words' => ['nullable', 'required_if:terms.lease,other', 'string', 'max:40'],
            'terms.rent_year' => $money, 'terms.psm_from' => $money, 'terms.psm_to' => [...$money, 'gte:terms.psm_from'], 'terms.outgoings' => $money, 'terms.lease_term' => ['nullable', 'string', 'max:60'], 'terms.lease_ends' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'terms.second_type' => ['nullable', 'string', 'max:40', 'different:category'], 'terms.auction_place' => ['nullable', 'string', 'max:120'],
        ];
    }

    public const WORDS = ['auction_on.required_if' => 'Choose the day and time of the auction.', 'terms.lease_words.required_if' => 'Type how long, such as 18 months.', 'terms.psm_to.gte' => 'The higher price cannot be less than the lower one.', 'terms.lease_ends.after_or_equal' => 'This day is over. Choose today or a later day.', 'terms.second_type.different' => 'Choose another type than the first one.'];

    public static function month(int $week): int
    {
        return (int) round($week * 52 / 12);
    }

    /**
     * What the page of the home says about it.
     *
     * @return list<array{label: string, value: string}>
     */
    public static function said(Listing $home): array
    {
        $terms = $home->terms ?? [];
        $money = fn (mixed $sum): string => '$'.number_format((int) $sum);
        $isShop = $home->kind->value === 'commercial';
        $said = [
            'Also' => $terms['second_type'] ?? null,
            'Way of selling' => $home->is_rental ? null : (self::AUTHORITIES[(string) $home->authority] ?? null),
            'Auction at' => $home->is_rental || $home->authority !== 'auction' ? null : ($terms['auction_place'] ?? null),
            'Rent a month' => $home->is_rental && ! $isShop && $home->rent_week !== null && ($terms['show'] ?? 'week') === 'week' ? $money(self::month($home->rent_week)) : null,
            'Rent a week' => $home->is_rental && ! $isShop && $home->rent_week !== null && ($terms['show'] ?? 'week') === 'month' ? $money($home->rent_week) : null,
            'Lease' => ($terms['lease'] ?? null) === 'other' ? ($terms['lease_words'] ?? null) : (self::LEASES[(string) ($terms['lease'] ?? '')] ?? null),
            'Per square metre a year' => match (true) {
                isset($terms['psm_from'], $terms['psm_to']) => $money($terms['psm_from']).' to '.$money($terms['psm_to']), isset($terms['psm_from']) => 'From '.$money($terms['psm_from']), isset($terms['psm_to']) => 'Up to '.$money($terms['psm_to']), default => null,
            },
            'Outgoings a year, about' => isset($terms['outgoings']) ? $money($terms['outgoings']) : null,
            'Lease term' => $terms['lease_term'] ?? null,
            'Lease now ends' => isset($terms['lease_ends']) ? CarbonImmutable::parse($terms['lease_ends'])->format('j F Y') : null,
        ];

        return array_map(fn (string $label, string $value): array => ['label' => $label, 'value' => $value], array_keys($found = array_filter($said, filled(...))), array_values($found));
    }
}
