<?php

declare(strict_types=1);

namespace App\Modules\Tasks;

use App\Platform\Roles\Role;

/** Ready lists of steps for work that comes back. Someone can change every step before they save it. */
final class Lists
{
    private const ALL = [
        'listing' => ['New listing', [Role::Agent, Role::Agency, Role::Staff], ['Sign the authority to sell', 'Order the contract from the conveyancer', 'Book photos and floor plan', 'Write the listing and check it', 'Set the price or price guide', 'Choose the package', 'Set the open homes', 'Publish and send the link to the seller']],
        'open' => ['Open home day', [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager], ['Print the QR code for the door', 'Put out the signs', 'Open windows and lights', 'Check in every visitor', 'Lock doors and windows', 'Thank visitors and ask what they think', 'Tell the seller how it went']],
        'sold' => ['Sold, until settlement', [Role::Agent, Role::Agency, Role::Staff], ['Send the signed contract to both sides', 'Check that the deposit came', 'Follow the finance date', 'Follow the building check', 'Book the last visit before settlement', 'Hand over the keys', 'Ask for a review']],
        'starter' => ['Someone new in the team', [Role::Agency], ['Invite them to the team', 'Check the licence', 'Choose what they may do', 'Show them the leads board', 'Give them their first homes', 'Talk after one week']],
        'rental' => ['New rental', [Role::PropertyManager, Role::Agent, Role::Agency], ['Sign the management agreement', 'Check smoke alarms, gas and electricity', 'Take photos and write the condition report', 'Publish the rental', 'Hold the open home', 'Check the applications', 'Sign the lease and take the bond']],
        'client' => ['New buyer', [Role::BuyersAgent], ['Sign the agreement', 'Write down what they need and what they do not want', 'Check the budget and the loan', 'Set up the search', 'Send the first five homes', 'Plan the first visits']],
        'ready' => ['Get my home ready', [Role::Seller], ['Fix what is small and broken', 'Clear every room', 'Tidy the garden and the front door', 'Clean the windows', 'Find rates, plans and permits', 'Choose a conveyancer', 'Book the photos']],
        'buy' => ['Before I buy', [Role::Buyer], ['Talk to a bank or broker', 'Write down what I need', 'Save a search', 'Visit at least five homes', 'Read the contract with a conveyancer', 'Get a building and pest check', 'Make an offer']],
        'share' => ['My first week of sharing', [Role::Socialiser, Role::Community], ['Add my photo', 'Share one home with one friend', 'Share one post for everyone', 'Invite one person', 'Look at who came']],
        'advert' => ['A new advert', [Role::Advertiser], ['Choose the suburbs', 'Pick one good photo', 'Write what makes us different', 'Publish the advert', 'Answer the first leads the same day']],
        'approve' => ['A new agency', [Role::Admin], ['Check the ABN and the licence', 'Welcome them by phone', 'Connect their CRM', 'Check their first homes', 'Call again after two weeks']],
    ];

    /** @return list<array{key: string, title: string, steps: list<string>}> */
    public static function for(Role $role): array
    {
        $found = [];

        foreach (self::ALL as $key => [$title, $roles, $steps]) {
            if (in_array($role, $roles, true)) {
                $found[] = ['key' => $key, 'title' => $title, 'steps' => $steps];
            }
        }

        return $found;
    }
}
