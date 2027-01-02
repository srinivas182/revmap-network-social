<?php

declare(strict_types=1);

namespace App\Modules\Stays;

/** The words to choose from when someone adds a stay. */
final class Lists
{
    public const KINDS = ['House', 'Apartment', 'Cottage', 'Cabin', 'Villa', 'Loft', 'Bungalow', 'Condo', 'Farm', 'Guesthouse', 'Barn', 'Tiny home'];

    public const ROOMS = ['Outside', 'Living', 'Kitchen', 'Dining', 'Bedroom 1', 'Bedroom 2', 'Bedroom 3', 'Bedroom 4', 'Bedroom 5', 'Bathroom', 'Pool', 'Garden', 'View', 'Nearby', 'Other'];

    /** @var array<string, list<string>> in the order of the form */
    public const FEATURES = [
        'General' => ['Bathtub', 'Outdoor shower', 'Hair dryer', 'Shampoo', 'Hot water', 'Bed linen', 'Towels', 'Iron', 'Clothes storage', 'Private entrance'],
        'Kitchen' => ['Kitchen', 'Dishwasher', 'Coffee maker', 'Oven', 'Microwave', 'Fridge', 'Freezer', 'Kettle', 'Toaster', 'Pots and pans', 'Plates and cutlery', 'Dining table'],
        'Indoor' => ['Wifi', 'Study', 'Washer', 'Dryer', 'Blackout blinds', 'Safe'],
        'Heating and cooling' => ['Air conditioning', 'Heating', 'Open fireplace', 'Ceiling fan', 'Portable fan'],
        'Entertainment' => ['TV', 'Game console', 'Pool table', 'Home theatre', 'Board games', 'Books', 'Sound system', 'Table tennis'],
        'Family' => ['Crib', 'Travel crib', 'Highchair', 'Outdoor playground', 'Children’s books and toys', 'Baby bath', 'Baby gate'],
        'Outdoor' => ['Pool', 'Hot tub', 'BBQ grill', 'Patio or balcony', 'Backyard', 'Outdoor area', 'Fire pit', 'Outdoor dining', 'Sauna', 'Gym', 'Bikes', 'Kayaks', 'Beach gear'],
        'Parking' => ['Free parking', 'Garage', 'EV charger', 'Street parking'],
        'Near by' => ['Beach access', 'Waterfront', 'Lake access', 'Ski-in and ski-out', 'Walk to shops', 'Golf course'],
        'Views' => ['Ocean view', 'Beach view', 'Mountain view', 'Lake view', 'City skyline view', 'Garden view'],
        'Accessibility' => ['Step-free entrance', 'Wide entrance', 'Accessible parking', 'Step-free shower', 'One storey', 'Grab rails', 'Lift'],
        'Home safety' => ['Smoke alarm', 'Carbon monoxide alarm', 'Fire extinguisher', 'First aid kit', 'Outdoor cameras', 'Pool fence'],
        'Services' => ['Pets allowed', 'Self check-in', 'Long stays, 28 days or more', 'Breakfast', 'Cleaning during the stay', 'Luggage storage'],
        'Not included' => ['No smoking', 'No parties', 'No children under 12', 'No linen'],
    ];

    /** How far it is, as the owner says it. Guests ask this most, and nobody at SRE can know it. */
    public const NEAR = ['Beach', 'Shops', 'Restaurants and cafes', 'Public transport', 'Airport', 'Hospital or doctor'];

    public const PAYS = ['now' => 'All of it, to book', 'part' => 'A part to book, the rest at the property', 'arrival' => 'Only at the property'];

    public const CANCEL = ['flexible' => 'Money back until 1 day before', 'week' => 'Money back until 7 days before', 'fortnight' => 'Money back until 14 days before', 'none' => 'No money back', 'own' => 'My own rule'];

    public const RIGHTS = ['owner' => 'I own it', 'manager' => 'I manage it for the owner', 'tenant' => 'I rent it, and my lease allows it'];

    /** @return list<string> */
    public static function features(): array
    {
        return array_merge(...array_values(self::FEATURES));
    }
}
