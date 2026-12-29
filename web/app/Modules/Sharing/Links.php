<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Rewards\Contracts\MayEarn;
use App\Modules\Sharing\Contracts\ShareLinks;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Makes share links, and the words that say that someone may earn. */
final readonly class Links implements ShareLinks
{
    public function __construct(private GroupAccounts $groups, private Features $features, private Settings $settings, private MayEarn $earns) {}

    /**
     * @param  int|null  $for  a group, 0 for themselves, or null for what they chose last
     * @return array{id: int, link: string, ad: string|null, for: int|null, groups: list<array{id: int, name: string}>}
     */
    public function make(User $user, string $path, string $title, ?int $for, bool $remember = true): array
    {
        $groups = $this->groups->of($user);
        // The page of a group counts for that group, when this person helps it.
        $about = preg_match('#^/groups/[a-z0-9-]*?(\d+)$#', $path, $found) === 1 ? (int) $found[1] : 0;
        $own = in_array($about, array_column($groups, 'id'), true) ? $about : null;
        $wanted = $for ?? $own ?? ($groups !== [] && $groups[0]['isFirst'] ? $groups[0]['id'] : 0);
        $group = array_values(array_filter($groups, fn (array $one): bool => $one['id'] === $wanted))[0] ?? null;
        $remember && $for !== null && $groups !== [] && $this->groups->choose($user, $group['id'] ?? null);
        $key = ['user_id' => $group['account'] ?? $user->id, 'by_user_id' => $group === null ? null : $user->id, 'path' => $path];
        DB::table('share_links')->insertOrIgnore([...$key, 'token' => Str::random(10), 'title' => $title, 'created_at' => now()]);

        $link = DB::table('share_links')->where($key)->first(['id', 'token']);

        return ['id' => (int) $link?->id, 'link' => url("/s/{$link?->token}"), 'ad' => $this->ad($user, $group['name'] ?? null, $path), 'for' => $group['id'] ?? null, 'groups' => array_map(fn (array $one): array => ['id' => $one['id'], 'name' => $one['name']], $groups)];
    }

    /** Only who can get money from this page has something to say. */
    public function ad(User $user, ?string $group, ?string $path = null): ?string
    {
        if (! $this->features->enabled('rewards.on', $user) || ! $this->earns->by($path)) {
            return null;
        }

        return $group === null ? (string) $this->settings->get('sharing.ad') : str_replace('{group}', $group, (string) $this->settings->get('sharing.ad-group'));
    }
}
