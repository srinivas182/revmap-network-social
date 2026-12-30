<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

/** The 51 activities of the reward model of Wes, version 6, with their tier and points. Only tier 3 to 5 can bring money. */
final class Activities
{
    public const TIERS = [0 => 'Warning', 1 => 'Looks', 2 => 'Interest', 3 => 'Serious', 4 => 'Very serious', 5 => 'Result'];

    /** Steps that bring money for people who shared this home. Their points stand in the rule, and HQ can change them. */
    public const PAID = ['asked', 'booked', 'came', 'offered', 'contract', 'bought'];

    /** @var list<array{int, string, string, int, float|int, bool, string|null}> number, group, words, tier, points in the model, may bring money, where we count it */
    public const ALL = [
        [1, 'Network', 'Invite sent', 1, 0.5, false, null],
        [2, 'Network', 'Account made from an invite', 2, 3, false, null],
        [3, 'Network', 'Home shared by link', 1, 0.5, false, 'link'],
        [4, 'Network', 'Home shared on a social channel', 1, 0.5, false, 'social'],
        [5, 'Network', 'Shared link opened, new visitor', 1, 1, false, 'opened'],
        [6, 'Network', 'Shared link opened again', 1, 0.5, false, null],
        [7, 'Network', 'Visitor of a share joined', 2, 4, false, null],
        [8, 'Network', 'Agent brought to SRE', 4, 40, true, null],
        [9, 'Network', 'Local advertiser brought to SRE', 4, 35, true, null],
        [10, 'Buyers', 'Home opened, new visitor', 1, 1, false, 'people'],
        [11, 'Buyers', 'Home opened again', 1, 0.5, false, 'again'],
        [12, 'Buyers', 'More than two minutes on the page', 1, 1, false, null],
        [13, 'Buyers', 'Photos opened', 1, 0.75, false, 'photos'],
        [14, 'Buyers', 'Floor plan, video or 3D tour', 2, 2, false, 'plan'],
        [15, 'Buyers', 'Home saved', 2, 2, false, 'save'],
        [16, 'Buyers', 'Came back to the same home', 2, 3, false, null],
        [17, 'Buyers', 'Looked at similar homes', 1, 1, false, null],
        [18, 'Buyers', 'Counted the cost to buy', 2, 4, false, 'cost'],
        [19, 'Buyers', 'Asked the agent', 3, 12, true, 'asked'],
        [20, 'Buyers', 'Phone number of the agent opened', 3, 15, true, 'call'],
        [21, 'Buyers', 'Chat with the agent started', 3, 10, true, null],
        [22, 'Buyers', 'Chat with five messages or more', 3, 15, true, null],
        [23, 'Buyers', 'Video call booked', 3, 18, true, null],
        [24, 'Buyers', 'Video call attended', 4, 35, true, null],
        [25, 'Buyers', 'Offer sent', 4, 40, true, 'offered'],
        [26, 'Buyers', 'Offer made better', 4, 30, true, null],
        [27, 'Buyers', 'Folder made for saved homes', 2, 3, false, null],
        [28, 'Buyers', 'Shared with another member', 2, 4, false, 'member'],
        [29, 'Buyers', 'Notes of several members', 2, 5, false, null],
        [30, 'Buyers', 'Email through SRE', 3, 12, true, null],
        [31, 'Buyers', 'Inspection booked', 3, 20, true, 'booked'],
        [32, 'Buyers', 'Contract asked for', 4, 45, true, 'contract'],
        [33, 'Buyers', 'Came to the inspection', 4, 32, true, 'came'],
        [34, 'Buyers', 'Told the agent: I am interested', 3, 16, true, null],
        [35, 'Buyers', 'Told the agent: not interested', 2, 2, false, null],
        [36, 'Sellers', 'Appraisal asked for', 3, 14, true, null],
        [37, 'Sellers', 'Seller sent by a member', 4, 40, true, null],
        [38, 'Sellers', 'Agreement with the agent signed', 5, 150, true, null],
        [39, 'Own listing of the agent', 'Agent answered in time', 3, 10, false, null],
        [40, 'Own listing of the agent', 'Agent connected a buyer', 4, 30, false, null],
        [41, 'Own listing of the agent', 'Agent sold the own listing', 5, 120, false, null],
        [42, 'Agents for each other', 'Agent brought a buyer to another agent', 5, 120, true, null],
        [43, 'Local business', 'Advert seen', 1, 0.25, false, null],
        [44, 'Local business', 'Advert pressed', 1, 0.5, false, null],
        [45, 'Local business', 'Business connected with a buyer or seller', 4, 30, true, null],
        [46, 'Local business', 'Business earned from it', 5, 100, true, null],
        [47, 'Result', 'Under offer, not sold', 4, 50, true, null],
        [48, 'Result', 'Sold to somebody who came through a share', 5, 150, true, 'bought'],
        [49, 'Result', 'Sale settled', 5, 200, true, null],
        [50, 'Trust', 'Identity checked', 2, 2, false, null],
        [51, 'Trust', 'Fraud sign', 0, 0, false, null],
    ];
}
