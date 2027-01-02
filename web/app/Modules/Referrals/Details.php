<?php

declare(strict_types=1);

namespace App\Modules\Referrals;

use Illuminate\Validation\Rule;

/** What an agent wants to know before the first call. Each kind of lead has its own few questions. */
final class Details
{
    public const TYPES = ['residential' => 'Residential', 'commercial' => 'Commercial', 'rural' => 'Rural', 'land' => 'Land'];

    public const WHEN = ['now' => 'As soon as possible', 'three' => 'In 3 months', 'six' => 'In 6 months', 'year' => 'In a year', 'looking' => 'Only looking'];

    public const TENURE = ['empty' => 'Empty', 'owner' => 'The owner lives there', 'let' => 'Let to somebody now'];

    public const LOAN = ['cash' => 'Pays cash', 'yes' => 'Has a yes from a bank', 'no' => 'Not asked a bank yet'];

    /** @return array<string, list<mixed>> */
    public static function rules(Kind $kind): array
    {
        $isOwner = $kind->goesToSre();

        return [
            'details' => ['nullable', 'array:type,value,when,tenure,loan,beds,people,pets'],
            'details.type' => [$isOwner ? 'required' : 'nullable', Rule::in(array_keys(self::TYPES))],
            'details.value' => [$isOwner ? 'required' : 'nullable', 'integer', 'min:1', 'max:1000000000'],
            'details.when' => [$isOwner ? 'required' : 'nullable', Rule::in(array_keys(self::WHEN))],
            'details.tenure' => [$isOwner ? 'required' : 'nullable', Rule::in(array_keys(self::TENURE))],
            'details.loan' => ['nullable', Rule::in(array_keys(self::LOAN))],
            'details.beds' => ['nullable', 'integer', 'min:0', 'max:20'],
            'details.people' => ['nullable', 'integer', 'min:1', 'max:20'],
            'details.pets' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * The rent of a shop or an office is said for a year, of a home for a week (Hitesh, 2 January 2027). It is written down, so an older lead keeps its meaning.
     *
     * @param  array<string, mixed>|null  $said
     * @return array<string, mixed>|null
     */
    public static function measured(Kind $kind, ?array $said): ?array
    {
        return $kind === Kind::Investor && ($said['type'] ?? '') === 'commercial' ? [...$said, 'per' => 'year'] : $said;
    }

    public const WORDS = ['details.type.required' => 'Choose the kind of property.', 'details.when.required' => 'Choose when.', 'details.value.required' => 'Write about how much.', 'details.tenure.required' => 'Choose how the home is now.', 'details.value.min' => 'Type a number above 0.', 'details.value.integer' => 'Type only numbers.'];

    /**
     * The same answers as lines to read.
     *
     * @param  array<string, mixed>|null  $said
     * @return list<array{label: string, value: string}>
     */
    public static function lines(Kind $kind, ?array $said): array
    {
        $said ??= [];
        $money = isset($said['value']) ? '$'.number_format((int) $said['value']) : null;
        $lines = [
            'Kind of property' => self::TYPES[(string) ($said['type'] ?? '')] ?? null,
            match ($kind) {
                Kind::Buyer => 'Budget, up to', Kind::Tenant => 'Rent a week, up to', Kind::Seller => 'Value, about', Kind::Investor => ($said['per'] ?? '') === 'year' ? 'Rent a year, about' : 'Rent a week, about'
            } => $money,
            $kind->goesToSre() ? ($kind === Kind::Seller ? 'Wants to sell' : 'Wants to let') : 'Wants to move' => self::WHEN[(string) ($said['when'] ?? '')] ?? null,
            'The home is now' => self::TENURE[(string) ($said['tenure'] ?? '')] ?? null,
            'Money' => self::LOAN[(string) ($said['loan'] ?? '')] ?? null,
            'Bedrooms, at least' => isset($said['beds']) ? (string) (int) $said['beds'] : null,
            'People who move in' => isset($said['people']) ? (string) (int) $said['people'] : null,
            'Pets' => $said['pets'] ?? null,
        ];

        return array_map(fn (string $label, mixed $value): array => ['label' => $label, 'value' => (string) $value], array_keys($found = array_filter($lines, filled(...))), array_values($found));
    }
}
