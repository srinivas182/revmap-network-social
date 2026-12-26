<?php

declare(strict_types=1);

namespace App\Modules\Network;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Who introduced whom. Every question starts at one member and looks down, never up. */
final class Family
{
    /** Deeper than this, people have nothing to do with the member any more. */
    public const DEPTH = 5;

    /** @return Builder<User> people who joined after the link of this member */
    public function direct(int $userId, ?CarbonImmutable $since = null): Builder
    {
        return User::query()->where('introduced_by', $userId)->where('is_group', false)->when($since !== null, fn (Builder $some) => $some->where('created_at', '>=', $since));
    }

    /** @return array<int, int> level => how many people, from 1 */
    public function levels(int $userId): array
    {
        $found = [];

        foreach (DB::select('with recursive tree as (select id, 1 as level from users where introduced_by = ? and not is_group union all select u.id, t.level + 1 from users u join tree t on u.introduced_by = t.id where t.level < ? and not u.is_group) select level, count(distinct id) as total from tree group by level order by level', [$userId, self::DEPTH]) as $one) {
            $found[(int) $one->level] = (int) $one->total;
        }

        return $found;
    }

    /** How many steps this person is under the member. Null when they are not, or too far. */
    public function level(int $userId, int $personId): ?int
    {
        $now = $personId;

        for ($level = 1; $level <= self::DEPTH; $level++) {
            $now = User::query()->whereKey($now)->value('introduced_by');

            if ($now === null || (int) $now === $userId) {
                return $now === null || $personId === $userId ? null : $level;
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, int> member => how many people they brought themselves
     */
    public function brought(array $ids): array
    {
        return User::query()->toBase()->whereIn('introduced_by', $ids)->where('is_group', false)->selectRaw('introduced_by, count(*) as total')->groupBy('introduced_by')->pluck('total', 'introduced_by')->map(fn (mixed $one): int => (int) $one)->all();
    }
}
