<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Files\Contracts\FileStore;
use App\Modules\People\Contracts\Field;
use App\Modules\People\Contracts\PublicPeople;
use App\Platform\Roles\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class Showcase implements PublicPeople
{
    private const SELLERS = [Role::Agent, Role::Agency, Role::PropertyManager, Role::BuyersAgent];

    public function __construct(private readonly FileStore $files) {}

    public function agents(array $ids): array
    {
        $members = $this->active()->with('user:id,name,created_at')->whereIn('user_id', $ids)->orderBy('id')->get()->groupBy('user_id');
        $profiles = AgentProfile::query()->whereKey($ids)->get()->keyBy('user_id');
        $found = [];

        foreach ($members as $id => $roles) {
            $profile = $profiles->get($id);
            $user = $roles->firstOrFail()->user;

            if ($profile !== null && ! $profile->is_shown) {
                continue;
            }

            $found[(int) $id] = [
                'id' => $user->id, 'name' => $user->name, 'slug' => Str::slug($user->name)."-{$user->id}", 'photo' => $this->address($profile?->photo, 'm'), 'headline' => $profile?->headline, 'about' => $profile?->about, 'phone' => $profile?->phone,
                'agencyId' => $roles->first(fn (Membership $one): bool => $one->agency_id !== null)?->agency_id, 'since' => $user->created_at->toDateString(), 'worksIn' => $profile->works_in ?? [], 'showsCosts' => $profile->show_costs ?? true,
            ];
        }

        return $found;
    }

    public function agencies(array $ids): array
    {
        $agencies = Agency::query()->whereKey($ids)->whereHas('memberships', fn (Builder $one) => $one->where(['role' => Role::Agency->value, 'status' => 'active']))->get();
        $profiles = AgencyProfile::query()->whereKey($agencies->modelKeys())->get()->keyBy('agency_id');
        $people = $this->active()->whereIn('agency_id', $agencies->modelKeys())->orderBy('id')->get(['agency_id', 'user_id'])->groupBy('agency_id');

        return $agencies->mapWithKeys(function (Agency $one) use ($profiles, $people): array {
            $profile = $profiles->get($one->id);

            return [$one->id => [
                'id' => $one->id, 'name' => $one->name, 'slug' => Str::slug($one->name)."-{$one->id}", 'logo' => $this->address($profile?->logo, 'm'), 'colour' => $profile?->colour, 'about' => $profile?->about,
                'phone' => $profile?->phone, 'website' => $profile?->website, 'address' => $profile?->address, 'people' => array_values(($people->get($one->id) ?? collect())->map(fn (Membership $member): int => $member->user_id)->unique()->all()),
            ]];
        })->all();
    }

    public function findAgents(string $words, int $most): array
    {
        $like = '%'.addcslashes($words, '%_\\').'%';

        return array_values($this->active()->where(fn (Builder $any) => $any->whereHas('user', fn (Builder $user) => $user->whereLike('name', $like))->orWhereHas('agency', fn (Builder $agency) => $agency->whereLike('name', $like)))
            ->orderBy('user_id')->limit($most)->pluck('user_id')->unique()->all());
    }

    public function findGroups(string $words, int $most): array
    {
        return Check::query()->join('memberships', 'memberships.id', '=', 'membership_id')->where(['memberships.role' => Role::Community->value, 'memberships.status' => 'active', 'checks.status' => 'approved'])->whereLike('business_name', '%'.addcslashes($words, '%_\\').'%')
            ->orderBy('business_name')->orderByDesc('checks.id')->limit($most)->pluck('business_name', 'user_id')->map(fn (mixed $name): string => (string) $name)->all();
    }

    public function browse(string $kind, string $order, string $words, int $most, ?Field $field = null): array
    {
        $roles = ['buyers' => [Role::BuyersAgent], 'managers' => [Role::PropertyManager]][$kind] ?? [Role::Agent, Role::Agency];
        $like = $this->like($words);
        [$column, $way] = $this->order($order);

        return array_values($this->active()->whereIn('memberships.role', array_column($roles, 'value'))->join('users', 'users.id', '=', 'user_id')
            ->whereNotExists(fn ($hidden) => $hidden->from('agent_profiles')->whereColumn('agent_profiles.user_id', 'users.id')->where('is_shown', false))
            ->when($field !== null, fn (Builder $some) => $some->whereIn('user_id', $this->in($field)))
            ->when($words !== '', fn (Builder $some) => $some->where(fn (Builder $any) => $any->whereLike('users.name', $like)->orWhereHas('agency', fn (Builder $agency) => $agency->whereLike('name', $like))))
            ->groupBy('users.id', 'users.name', 'users.created_at')->orderBy("users.{$column}", $way)->orderBy('users.id', $way)->limit($most)->pluck('users.id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function browseAgencies(string $order, string $words, int $most, ?Field $field = null): array
    {
        [$column, $way] = $this->order($order);

        return array_values(Agency::query()->whereHas('memberships', fn (Builder $one) => $one->where(['role' => Role::Agency->value, 'status' => 'active']))
            ->when($words !== '', fn (Builder $some) => $some->whereLike('name', $this->like($words)))
            // An agency does what its people do.
            ->when($field !== null, fn (Builder $some) => $some->whereIn('id', $this->active()->select('agency_id')->whereNotNull('agency_id')->whereIn('user_id', $this->in($field))))
            ->orderBy($column, $way)->orderBy('id', $way)->limit($most)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all());
    }

    public function working(array $ids, Field $field): array
    {
        $found = $ids === [] ? [] : $this->in($field)->whereKey($ids)->pluck('id')->flip()->all();

        return array_values(array_filter($ids, fn (int $id): bool => isset($found[$id])));
    }

    /**
     * Who works with this kind of property. Who was never asked counts as residential, because most agents are.
     *
     * @return Builder<User>
     */
    private function in(?Field $field): Builder
    {
        $said = fn (string $sign): callable => fn ($profile) => $profile->from('agent_profiles')->whereColumn('agent_profiles.user_id', 'users.id')->whereRaw($sign, $sign === 'works_in @> ?' ? [json_encode([$field?->value])] : []);

        return User::query()->select('id')->where(fn (Builder $any) => $any->whereExists($said('works_in @> ?'))->when($field === Field::Residential, fn (Builder $or) => $or->orWhereNotExists($said('works_in is not null'))));
    }

    private function like(string $words): string
    {
        return '%'.addcslashes($words, '%_\\').'%';
    }

    /** @return array{'created_at'|'name', 'asc'|'desc'} */
    private function order(string $order): array
    {
        return ['old' => ['created_at', 'asc'], 'a-z' => ['name', 'asc'], 'z-a' => ['name', 'desc']][$order] ?? ['created_at', 'desc'];
    }

    public function agentsAfter(int $id, int $most): array
    {
        return array_values($this->active()->where('user_id', '>', $id)->orderBy('user_id')->distinct()->limit($most)->pluck('user_id')->all());
    }

    public function agenciesAfter(int $id, int $most): array
    {
        return array_values(Membership::query()->where(['role' => Role::Agency->value, 'status' => 'active'])->where('agency_id', '>', $id)->orderBy('agency_id')->distinct()->limit($most)->pluck('agency_id')->all());
    }

    /** @param array{place: string, path: string, width: int, height: int}|null $picture */
    public function address(?array $picture, string $size): ?string
    {
        return $picture === null ? null : $this->files->url($picture['place'], "{$picture['path']}-{$size}.webp");
    }

    /** @return Builder<Membership> */
    private function active(): Builder
    {
        return Membership::query()->where('status', 'active')->whereIn('role', array_column(self::SELLERS, 'value'))->whereHas('user', fn (Builder $user) => $user->whereNull('suspended_at'));
    }
}
