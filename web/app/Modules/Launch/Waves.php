<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Platform\Features\Audience;
use App\Platform\Features\Features;

/** In which order the switches open. A test checks that no switch is forgotten. */
final readonly class Waves
{
    /** @var array<string, array{title: string, words: string, together: bool, keys: list<string>}> */
    public const ALL = [
        'safety' => ['title' => 'Safety first', 'words' => 'Open these for everyone before anybody joins. The virus check needs its own server first, so it has its own button in Modules.', 'together' => true, 'keys' => ['access.authenticator', 'access.trust', 'access.was-this-you', 'access.leaked-passwords', 'access.puzzle', 'module.shield', 'module.watchover', 'control.second-person', 'listings.reports']],
        'first' => ['title' => 'Agencies and buyers', 'words' => 'The first launch: homes, stays, search, questions, visits, packages and help.', 'together' => true, 'keys' => ['control.find', 'site.public', 'module.stays', 'stays.fee', 'stays.pay-path', 'module.mailbox', 'access.other-accounts', 'launch.old-links', 'search.site', 'search.map', 'search.plain-words', 'search.ai', 'search.alerts', 'module.sharing', 'leads.on', 'leads.calls', 'inbox.on', 'support.on', 'inspections.on', 'inspections.weekly', 'feeds.self-service', 'feeds.agents', 'billing.on', 'billing.packages', 'billing.codes', 'reports.on', 'listings.helper', 'listings.photo-rooms', 'assistant.ask', 'assistant.tools', 'module.ideas', 'module.helper', 'module.tasks', 'module.contacts', 'module.referrals', 'module.papers', 'module.pulse', 'module.workflows', 'module.tools', 'module.meet', 'people.right-role']],
        'more' => ['title' => 'More for everyone', 'words' => 'After the first weeks, when the basics run well.', 'together' => true, 'keys' => ['assistant.anything', 'assistant.calls', 'module.clients', 'boosts.on', 'early.on', 'early.mark', 'market.prices', 'reports.make', 'module.moments', 'sharing.today', 'sharing.reels', 'sharing.invites', 'sharing.top', 'sharing.canva', 'offers.campaigns', 'module.network', 'regions.waiting', 'module.reviews', 'tools.checks', 'module.records', 'records.photo-rooms', 'records.soldly', 'ideas.wall', 'people.more-roles']],
        'law' => ['title' => 'After the lawyer and the accountant', 'words' => 'Money for members, selling, offers and renting. Each one opens by itself, by hand, once its words are approved.', 'together' => false, 'keys' => ['module.subscriptions', 'subscriptions.pay', 'messages.news', 'module.campaigns', 'module.measure', 'module.social', 'rewards.on', 'wallet.on', 'sharing.earn', 'module.groups', 'module.rooms', 'groups.gifts', 'module.payouts', 'payouts.send', 'module.sellers', 'sellers.alone', 'sellers.report', 'module.offers', 'module.rentals', 'market.range', 'referrals.bonus', 'referrals.tenant', 'referrals.pay']],
        'outside' => ['title' => 'After another company says yes', 'words' => 'A CRM that adds us, the app stores, a text service, Soldly, a lender for pay at settlement, or the virus check on its own server.', 'together' => false, 'keys' => ['assistant.voice', 'billing.settlement', 'feeds.eagle', 'feeds.vault', 'feeds.rex', 'feeds.reapit', 'feeds.other', 'feeds.soldly', 'feeds.soldly-connect', 'access.app', 'messages.push', 'messages.texts', 'inspections.texts', 'shield.files']],
        'team' => ['title' => 'Only for the team', 'words' => 'These stay as they are.', 'together' => false, 'keys' => ['module.design-guide', 'launch.pilot']],
    ];

    private const STEPS = [Audience::Off, Audience::Team, Audience::Pilot, Audience::Everyone];

    public function __construct(private Features $features) {}

    /** @return list<array{key: string, title: string, words: string, together: bool, switches: list<array{key: string, name: string, audience: string}>, counts: array<string, int>}> */
    public function view(): array
    {
        $names = $this->features->definitions();

        return array_map(function (string $key, array $wave) use ($names): array {
            $switches = [];

            foreach ($wave['keys'] as $one) {
                $switches[] = ['key' => $one, 'name' => $names[$one]->name, 'audience' => $this->features->audience($one)->value];
            }

            return ['key' => $key, 'title' => $wave['title'], 'words' => $wave['words'], 'together' => $wave['together'], 'switches' => $switches, 'counts' => array_count_values(array_column($switches, 'audience'))];
        }, array_keys(self::ALL), self::ALL);
    }

    /** Opens a wave up to here. It never takes a switch back that is open wider already. */
    public function open(string $wave, Audience $to, string $reason): int
    {
        $changed = 0;

        foreach (self::ALL[$wave]['keys'] as $key) {
            if (array_search($this->features->audience($key), self::STEPS, true) < array_search($to, self::STEPS, true)) {
                $this->features->change($key, $to, $reason);
                $changed++;
            }
        }

        return $changed;
    }

    public function close(string $wave, string $reason): int
    {
        $open = array_filter(self::ALL[$wave]['keys'], fn (string $key): bool => $this->features->audience($key) !== Audience::Off);
        array_walk($open, fn (string $key) => $this->features->change($key, Audience::Off, $reason));

        return count($open);
    }
}
