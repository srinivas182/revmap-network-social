<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use Illuminate\Support\Str;
use LogicException;

/** What joining gives, for each kind of person. Our own words, and no promise of money. */
final class JoinAnswers
{
    private const KINDS = [
        'agent' => ['/\b(agents?|agency|agencies|principal|office|crm|listings?)\b/', 'agents', 'Agents keep the CRM they have, and their homes come here by themselves. There is no monthly fee: you pay only for the packages you choose.', ['Your own page, with your homes for sale and sold', 'A lead goes to one agent only, and is never sold to others', 'Your own link, so people who come through it stay yours for 90 days', 'Visits, messages and leads on one board, also on your phone']],
        'community' => ['/\b(club|school|charity|charities|community|group|fundrais\w*)\b/', 'community', 'Clubs, schools and charities can register as a group, and members share homes with people they know.', ['It is free to join', 'The group sees how many people opened its links', 'We check each group before it starts']],
        'advertiser' => ['/\b(advertis\w*|my business|tradie|plumber|removalist|broker|cleaner)\b/', null, 'A local business can show an advert on homes in the postcodes it chooses.', ['You see how often it was seen and opened', 'A person who asks for a quote is your lead, and nobody else gets it']],
        'seller' => ['/\b(sell|selling|seller|vendor|landlord)\b/', 'sellers', 'Your agent lists your home, and people nearby help it travel by sharing it.', ['See which agents have homes in your suburb', 'Photos, open times, map and schools on one page', 'A hidden address stays hidden']],
        'buyer' => ['/./', 'buyers', 'Joining is free and takes about two minutes.', ['Save homes, and share a folder with your family', 'Hear first when a home fits', 'Your visits and messages in one place']],
    ];

    /** @return array{text: string, points: list<string>, steps: list<array{kind: string, label: string, href: string}>} */
    public static function of(string $question): array
    {
        $text = Str::lower($question);

        foreach (self::KINDS as $role => [$words, $page, $say, $points]) {
            if (preg_match($words, $text) === 1) {
                return ['text' => $say, 'points' => $points, 'steps' => [['kind' => 'link', 'label' => 'Join', 'href' => "/join?role={$role}"], ...($page === null ? [] : [['kind' => 'link', 'label' => 'How it works', 'href' => "/for/{$page}"]])]];
            }
        }

        throw new LogicException('The last kind fits everyone.');
    }

    /**
     * One friendly line, after an answer that was useful.
     *
     * @return array{text: string, label: string, href: string}
     */
    public static function invite(?string $wish): array
    {
        return match ($wish) {
            'sell', 'manage' => ['text' => 'With a free account you can follow what sells near you.', 'label' => 'Join free', 'href' => '/join?role=seller'],
            default => ['text' => 'With a free account you can save homes and hear first about new ones.', 'label' => 'Join free', 'href' => '/join?role=buyer'],
        };
    }
}
