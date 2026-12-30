<?php

declare(strict_types=1);

namespace App\Modules\Groups;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Ledger\Contracts\Ledger;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Opens the account of a group, and knows who acts for it. */
final readonly class Accounts implements GroupAccounts
{
    /** Mail to this address goes to the managers. Nobody owns it, and nobody can sign in with it. */
    public const DOMAIN = '@groups.invalid';

    public function __construct(private Memberships $memberships, private Features $features, private Audit $audit, private Ledger $ledger) {}

    /** The groups someone manages. The first time after SRE checked a group, its account is opened here. */
    public function open(User $user): void
    {
        $checked = $this->memberships->group($user);

        if ($checked === null || Group::query()->where('abn', $checked['abn'])->exists()) {
            return;
        }

        DB::transaction(function () use ($user, $checked): void {
            $account = new User(['name' => $checked['name'], 'email' => 'group-'.Str::lower(Str::random(16)).self::DOMAIN]);
            $account->forceFill(['is_group' => true, 'introduced_by' => null])->save();
            $group = Group::query()->create(['account_id' => $account->id, 'legal_name' => $checked['name'], 'abn' => $checked['abn'], 'name' => mb_substr($checked['name'], 0, 120)]);
            $group->people()->create(['user_id' => $user->id, 'role' => 'manager', 'status' => 'active', 'is_first' => true, 'since' => now()]);
            $this->audit->record('group.opened', "group:{$group->id}", after: ['name' => $group->name]);
        });
    }

    public function of(User $user): array
    {
        if (! $this->features->enabled('module.groups', $user)) {
            return [];
        }

        return array_values(Person::query()->with('group')->where(['user_id' => $user->id, 'status' => 'active'])->whereHas('group', fn (Builder $one) => $one->where('status', 'live'))->orderByDesc('is_first')->orderBy('id')->get()
            ->map(fn (Person $one): array => ['id' => $one->group->id, 'account' => $one->group->account_id, 'name' => $one->group->name, 'isManager' => $one->role === 'manager', 'isFirst' => $one->is_first])->all());
    }

    public function choose(User $user, ?int $groupId): void
    {
        Person::query()->where('user_id', $user->id)->where('is_first', true)->where('group_id', '<>', $groupId ?? 0)->update(['is_first' => false]);
        $groupId === null || Person::query()->where(['user_id' => $user->id, 'group_id' => $groupId])->update(['is_first' => true]);
    }

    public function managers(int $accountId): array
    {
        return array_values(User::query()->whereNull('suspended_at')->whereIn('id', Person::query()->select('user_id')->where(['role' => 'manager', 'status' => 'active'])->whereHas('group', fn (Builder $one) => $one->where('account_id', $accountId)))->orderBy('id')->get()->all());
    }

    public function named(array $groupIds): array
    {
        return Group::query()->whereKey($groupIds)->pluck('name', 'id')->all();
    }

    public function business(int $accountId): ?array
    {
        $group = Group::query()->where('account_id', $accountId)->first();

        return $group === null ? null : ['name' => $group->name, 'abn' => $group->abn];
    }

    public function managed(int $userId): array
    {
        return array_values(Group::query()->whereHas('people', fn (Builder $one) => $one->where(['user_id' => $userId, 'role' => 'manager', 'status' => 'active']))->pluck('account_id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function reached(): array
    {
        $all = [];

        foreach (Group::query()->with(['people' => fn ($one) => $one->where(['role' => 'manager', 'status' => 'active'])->whereNotNull('user_id')])->where('status', 'live')->whereNotNull('page')->lazyById(200) as $group) {
            $goal = (int) ($group->page['goal'] ?? 0);

            if ($goal > 0 && $this->ledger->earned($group->account_id) >= $goal) {
                $picture = $group->page['picture'] ?? null;
                $all[] = ['id' => $group->id, 'name' => $group->name, 'slug' => $group->slug(), 'goal' => $goal, 'picture' => $picture === null ? null : "/media/{$picture['place']}/{$picture['path']}-l.webp", 'managers' => array_values($group->people->pluck('user_id')->map(fn (mixed $id): int => (int) $id)->all())];
            }
        }

        return $all;
    }

    public function needs(User $user): ?string
    {
        return Group::query()->where('status', '<>', 'stopped')->whereHas('people', fn (Builder $one) => $one->where(['user_id' => $user->id, 'role' => 'manager', 'status' => 'active']))
            ->whereHas('people', fn (Builder $one) => $one->where(['role' => 'manager', 'status' => 'active']), '<', 3)->whereNotNull('live_at')->value('name');
    }

    public function near(string $address): array
    {
        $all = Group::query()->where('status', 'live')->whereNotNull('page')->orderBy('name')->limit(500)->get()->map(function (Group $one) use ($address): array {
            $suburb = $one->page['suburb'] ?? null;

            return ['account' => $one->account_id, 'name' => $one->name, 'suburb' => $suburb, 'isNear' => filled($suburb) && preg_match('/\b'.preg_quote((string) $suburb, '/').'\b/i', $address) === 1];
        });

        return array_slice(array_values($all->sortByDesc('isNear')->values()->all()), 0, 40);
    }
}
