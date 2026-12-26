<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Search\Contracts\HomeLists;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Features\Features;
use App\Platform\Helper\Made;
use App\Platform\Helper\ProvidesHelp;
use App\Platform\Helper\Sign;
use App\Platform\Helper\Topic;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Carbon\CarbonImmutable;

/** For members and groups who share: which homes, and why these. */
final readonly class SharingHelp implements ProvidesHelp
{
    public function __construct(private Features $features, private ShareTrail $trail, private HomeLists $lists) {}

    public function signs(User $user, RoleContext $role): array
    {
        if (! $this->isFor($user, $role)) {
            return [];
        }

        $mine = $this->trail->numbers($user->id);
        [$opened, $asked] = [$mine['steps']['opened'] ?? 0, $mine['steps']['asked'] ?? 0];
        $days = array_keys(array_filter($mine['days']));
        $last = $days === [] ? null : (int) CarbonImmutable::parse((string) max($days))->diffInDays(today());

        return array_values(array_filter([
            $opened >= 20 && $asked === 0 ? new Sign('share.nobody-asked', 'People open your links, and nobody asks yet', 'Send a home to one person who is looking, and say in one line why you thought of them. That works better than a post for everyone.', [['Opened', (string) $opened], ['Asked', '0']], '/shares', 'See my shares', priority: 3) : null,
            $mine['links'] > 0 && $last !== null && $last >= 14 ? new Sign('share.quiet', "Nobody came in {$last} days", 'There are new homes since then. Share one that someone you know would like.', [['Links', (string) $mine['links']], ['Days since the last visit', (string) $last]], '/share', 'Find a home', priority: 4) : null,
        ]));
    }

    public function topics(User $user, RoleContext $role): array
    {
        return $this->isFor($user, $role) ? [new Topic('share.picks', 'Which homes should I share?', 'Three homes, and why these', fn (): Made => $this->picks($user))] : [];
    }

    private function picks(User $user): Made
    {
        $shared = $this->trail->homes($user->id, 60);
        $like = [...$shared, ...$this->lists->saved($user->id)];
        $towns = array_unique(array_column($this->lists->some($like), 'suburb'));
        $rewards = $this->features->enabled('rewards.on', $user);
        $lines = [];
        $links = [];

        foreach ($this->lists->toShare($like, $shared, 3) as $at => $home) {
            $why = array_keys(array_filter([
                "it is in {$home['suburb']}, where you liked or shared homes before" => in_array($home['suburb'], $towns, true),
                'the agent set aside $'.number_format((int) $home['bonus']).' for people who share it' => $rewards && (int) $home['bonus'] > 0,
                'it has '.$home['photoCount'].' photos, so it looks good in a post' => $home['photoCount'] >= 5,
            ]));
            $lines[] = ($at + 1).". {$home['address']}, {$home['price']}. Why: ".($why === [] ? 'it is new on the site' : implode(', and ', $why)).'.';
            $links[] = ['label' => 'Share home '.($at + 1), 'href' => "/share/homes?home={$home['id']}"];
        }

        return $lines === [] ? new Made('There is no home with photos to share now. New homes come here as soon as they are listed.') : new Made(implode("\n", $lines)."\n\nThink of one person for each home before you send it.", 'Say in two short sentences for each home why it is a good one to share, and what kind of message fits. Keep the numbers 1 to 3 in front. Never say who should live there, and nothing about money for the reader.', words: 130, never: Made::NO_EARNINGS, links: $links);
    }

    private function isFor(User $user, RoleContext $role): bool
    {
        return in_array($role->role, [Role::Socialiser, Role::Community], true) && $this->features->enabled('sharing.earn', $user);
    }
}
