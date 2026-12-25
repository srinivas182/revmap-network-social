<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Panel;
use App\Platform\Overview\ProvidesPanels;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class AdvertsToday implements ProvidesPanels, ProvidesToday
{
    public function __construct(private readonly Features $features) {}

    public function kpis(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($user, $role)) {
            return [];
        }

        $live = $this->live($user)->count();

        return [new Kpi('Adverts showing', number_format($live), $live === 0 ? 'None' : 'Now', $live === 0 ? 'warn' : 'good', '/my-adverts', order: 20)];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($user, $role)) {
            return [];
        }

        $ending = $this->live($user)->where('ends_on', '<=', today()->addDays(14))->orderBy('ends_on')->limit(3)->get();

        return array_values($ending->map(fn (Advert $one): Task => new Task("Your advert in {$one->postcode} ends on {$one->ends_on->format('j F')}", $one->title, 'Keep it', "/my-adverts/new?again={$one->id}", 'warn', 5))->all());
    }

    /** @return Builder<Advert> */
    private function live(User $user): Builder
    {
        return Advert::query()->where(['user_id' => $user->id, 'status' => 'live'])->whereNull('paused_at')->where('is_resting', false)->where('starts_on', '<=', today())->where('ends_on', '>=', today());
    }

    private function mayUse(User $user, RoleContext $role): bool
    {
        return $role->role === Role::Advertiser && $this->features->enabled('billing.on', $user);
    }

    public function panels(User $user, RoleContext $role): array
    {
        if (! $this->mayUse($user, $role)) {
            return [];
        }

        $days = DB::table('advert_days')->whereIn('advert_id', Advert::query()->where('user_id', $user->id)->select('id'))->where('day', '>=', today()->subDays(27)->toDateString())->selectRaw('day, sum(clicks) as total')->groupBy('day')->pluck('total', 'day');

        return [new Panel('People who opened your adverts', 'columns', Panel::days($days), note: 'last 28 days', action: 'My adverts', href: '/my-adverts', order: 20)];
    }
}
