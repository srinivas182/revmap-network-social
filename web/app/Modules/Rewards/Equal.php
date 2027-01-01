<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Settings\Settings;

/**
 * Nobody did marketing that counts, and the bonus is still paid. People who shared and whose link was really opened come first.
 * Are they fewer than five, then community groups near the home take the empty places. Everyone gets the same.
 */
final readonly class Equal
{
    public const PEOPLE = 10;

    public const PLACES = 5;

    public function __construct(private ShareTrail $trail, private AgencyDirectory $directory, private GroupAccounts $groups, private OpenTimes $homes, private Settings $settings) {}

    /**
     * @return array{most: int, people: list<array{id: int, name: string, opened: int}>, groups: list<array{account: int, name: string, suburb: string|null, isNear: bool}>, picked: list<int>}
     */
    public function plan(Reward $pot): array
    {
        $source = $pot->source;
        $home = (int) $source->subject_id;
        // A part of a few cents helps nobody.
        $most = max(1, min(self::PEOPLE, intdiv($pot->left(), 100 * (int) $this->settings->get('rewards.equal-least'))));
        $people = array_slice($this->people($source), 0, $most);
        $groups = $this->groups->near((string) $this->homes->home($home)?->fullAddress);
        $empty = max(0, min(self::PLACES, $most) - count($people));

        return ['most' => $most, 'people' => $people, 'groups' => $groups, 'picked' => [...array_column($people, 'id'), ...array_column(array_slice($groups, 0, $empty), 'account')]];
    }

    /** @return list<array{id: int, name: string, opened: int}> whose link the most different people opened come first */
    private function people(Source $source): array
    {
        $team = $source->agency_id === null ? [] : array_keys($this->directory->everyone($source->agency_id));
        $opened = [];

        foreach ($this->trail->forHome((int) $source->subject_id) as $one) {
            $first = $one->shares[0] ?? null;

            // Opening your own link is not marketing.
            if ($first !== null && ! $first['own'] && $one->userId !== $first['user'] && ! in_array($first['user'], $team, true) && $first['user'] !== $source->user_id) {
                $opened[$first['user']] = ($opened[$first['user']] ?? 0) + 1;
            }
        }

        $least = (int) $this->settings->get('rewards.equal-opened');
        $opened = array_filter($opened, fn (int $count): bool => $count >= $least);
        arsort($opened);
        $names = User::query()->whereKey(array_keys($opened))->whereNull('suspended_at')->whereNull('closes_at')->where('is_staff', false)->pluck('name', 'id');

        return array_values(array_map(fn (int $id): array => ['id' => $id, 'name' => (string) $names[$id], 'opened' => $opened[$id]], array_filter(array_keys($opened), fn (int $id): bool => isset($names[$id]))));
    }
}
