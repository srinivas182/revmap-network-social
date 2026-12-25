<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Modules\Files\Contracts\FileStore;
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
                'agencyId' => $roles->first(fn (Membership $one): bool => $one->agency_id !== null)?->agency_id, 'since' => $user->created_at->toDateString(),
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
