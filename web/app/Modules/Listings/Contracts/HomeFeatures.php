<?php

declare(strict_types=1);

namespace App\Modules\Listings\Contracts;

/** Every feature that a person can tick, in the same six groups as on the old website. The form, the search and the page of a home use this one list. */
final class HomeFeatures
{
    public const COMMERCIAL = 'Commercial';

    /** In the order of Wes (31 December 2026). */
    public const GROUPS = [
        'General' => ['3 phase power', 'Architect design', 'Battery', 'Building awards', 'City views', 'Coastal location', 'Country views', 'Double glazing', 'Energy rated', 'Grey water system', 'Gym', 'Heritage home', 'Hill views', 'Hot water electric', 'Hot water gas', 'Mains gas', 'Mains power', 'Mains sewer', 'Mains water', 'New home', 'Off grid', 'One storey', 'Pets allowed', 'Septic system', 'Solar hot water', 'Solar panels', 'Tiny home', 'Two storey', 'Water tank', 'Water views', 'Waterfront'],
        'Indoor' => ['Alarm system', 'Broadband', 'Built-in robes', 'Butlers pantry', 'Chefs kitchen', 'Dishwasher', 'Ensuite', 'Floorboards', 'Furnished', 'Gas cooking', 'Intercom', 'Kitchen island', 'Laundry', 'Mezzanine floor', 'Mud room', 'NBN', 'Newly renovated', 'Open plan', 'Pay TV access', 'Rumpus room', 'Second living area', 'Smart home', 'Solid timber floors', 'Study', 'Walk-in robe', 'Wine cellar'],
        'Outdoor' => ['Allocated parking', 'Balcony', 'Carport', 'Courtyard', 'Covered alfresco', 'Covered parking', 'Deck', 'Double lock-up garage', 'Electric car charger', 'Fenced yard', 'Garage', 'Garden', 'Low maintenance garden', 'Off-street parking', 'Outdoor entertaining', 'Pool', 'Remote garage', 'Secure parking', 'Shed', 'Shed over 20 m²', 'Spa', 'Tennis court', 'Workshop'],
        'Heating / Cooling' => ['Air conditioning', 'Ceiling fans', 'Ducted cooling', 'Ducted heating', 'Electric in-slab heating', 'Evaporative cooling', 'Fireplace', 'Gas ducted heating', 'Gas heating', 'Heating', 'Hydronic heating', 'Reverse cycle air conditioning', 'Split system', 'Wood heating'],
        'Nearby' => ['Alpine region', 'ATM', 'Beaches', 'Cafes', 'Childcare', 'Food and coffee', 'Golf course', 'Hospitals or medical', 'Local gym', 'Parks or gardens', 'Private schools', 'Public transport', 'Restaurants', 'Supermarkets', 'Wineries'],
        'Accessibility' => ['Accessible parking', 'Bathroom rails', 'Disability access', 'Disabled bathroom', 'Lift', 'Lower cabinets', 'No steps', 'Non-slip floor', 'Ramped access', 'Roll-in shower', 'Wheelchair access', 'Wider doors'],
        // Only for offices, shops and other commercial places (Wes, 1 January 2027).
        self::COMMERCIAL => ['Boardroom', 'CBD access', 'Fit-out funding', 'Freeway access', 'Lease incentives', 'Loading docks', 'Outdoor space', 'Shower facilities', 'Signage options'],
    ];

    /** @return list<array{label: string, items: list<string>}> */
    public static function groups(bool $isCommercial = true): array
    {
        $groups = [];

        foreach (self::GROUPS as $label => $items) {
            $label === self::COMMERCIAL && ! $isCommercial || $groups[] = ['label' => $label, 'items' => $items];
        }

        return $groups;
    }

    /**
     * The features of one home under their titles. One that a CRM wrote in its own words stands under General.
     *
     * @param  list<string>  $features
     * @return list<array{label: string, items: list<string>}>
     */
    public static function sort(array $features): array
    {
        $known = array_merge(...array_values(self::GROUPS));
        $sorted = array_map(fn (array $group): array => ['label' => $group['label'], 'items' => array_values(array_filter($features, fn (string $one): bool => in_array($one, $group['items'], true) || ($group['label'] === 'General' && ! in_array($one, $known, true))))], self::groups());

        return array_values(array_filter($sorted, fn (array $group): bool => $group['items'] !== []));
    }
}
