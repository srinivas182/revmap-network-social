<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use App\Modules\Listings\Contracts\HomeViews;
use App\Modules\Listings\Contracts\OwnerHomes;
use App\Modules\Listings\Contracts\SoldHome;
use App\Platform\Features\Features;
use App\Platform\Overview\Kpi;
use App\Platform\Overview\Panel;
use App\Platform\Overview\ProvidesPanels;
use App\Platform\Overview\ProvidesToday;
use App\Platform\Overview\Task;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final readonly class SellersToday implements ProvidesPanels, ProvidesToday
{
    public function __construct(private Features $features, private OwnerHomes $homes, private Numbers $numbers, private HomeViews $views) {}

    public function kpis(User $user, RoleContext $role): array
    {
        if ($role->role !== Role::Seller || ! $this->features->enabled('module.sellers', $user)) {
            return [];
        }

        $live = array_filter($this->homes->of(array_values(Seller::query()->where(['user_id' => $user->id, 'status' => 'active'])->limit(20)->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->all())), fn (SoldHome $one): bool => $one->isLive);
        $sums = array_map(fn (SoldHome $one): array => $this->numbers->now($one->id), array_values($live));
        $total = fn (string $key): string => number_format(array_sum(array_column($sums, $key)));

        return $live === [] ? [] : [new Kpi('People looked', $total('people'), 'In 7 days', 'plain', '/sell', order: 1), new Kpi('Questions', $total('questions'), 'In 7 days', 'plain', '/sell', order: 2), new Kpi('Visits booked', $total('booked'), $total('came').' came', 'plain', '/sell', order: 3), new Kpi('Saved', $total('saves'), 'By buyers', 'plain', '/sell', order: 4)];
    }

    public function tasks(User $user, RoleContext $role): array
    {
        if (! $this->features->enabled('module.sellers', $user)) {
            return [];
        }

        $tasks = [];

        if ($role->role === Role::Seller) {
            $cards = Card::query()->with(['proofs', 'asks'])->where(['user_id' => $user->id, 'is_for_other' => false])->orderByDesc('id')->limit(10)->get();
            $invites = Seller::waitingFor($user);
            $invites->isNotEmpty() && $tasks[] = new Task($invites->count() === 1 ? 'Your agent invites you to your home' : 'Your agents invite you to your homes', 'One press, and you see it here.', 'Open', '/sell', 'good', 1);
            $invites->isEmpty() && $cards->isEmpty() && ! Seller::query()->where(['user_id' => $user->id, 'status' => 'active'])->exists() && $tasks[] = new Task('Add your home', 'It takes two minutes, and only you can see it.', 'Start', '/sell/cards/new', 'plain', 2);

            foreach ($cards as $card) {
                $step = SellController::step($card, null);
                $answers = $card->asks->where('status', 'answered')->count();
                $card->listing_id === null && $step === 'papers' && $tasks[] = new Task('Send another paper', $card->address(), 'Send', "/sell/cards/{$card->id}", 'warn', 1);
                $card->listing_id === null && $answers > 0 && $tasks[] = new Task($answers === 1 ? 'An agent answered you' : "{$answers} agents answered you", $card->address(), 'Compare', "/sell/cards/{$card->id}", 'good', 1);
            }

            foreach ($this->homes->of(array_values(Seller::query()->where(['user_id' => $user->id, 'status' => 'active'])->limit(20)->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->all())) as $home) {
                $home->payBy === $user->id && $home->needsPackage && $tasks[] = new Task('Your home is ready to go live', $home->address, 'Choose a package', "/publish?homes={$home->id}", 'good', 1);
            }
        }

        if (in_array($role->role, [Role::Agent, Role::Agency], true)) {
            $asks = Ask::query()->with('card')->where('agent_id', $user->id)->where(fn (Builder $any) => $any->where('status', 'asked')->orWhereNotNull('leave_asked_at'))->orderBy('id')->limit(5)->get();
            array_push($tasks, ...$asks->map(fn (Ask $one): Task => new Task($one->status === 'asked' ? 'An owner asks what you charge' : 'Your seller asks to end', $one->card->address(), 'Answer', "/sellers?ask={$one->id}", $one->status === 'asked' ? 'good' : 'warn', 1))->all());
        }

        return $tasks;
    }

    public function panels(User $user, RoleContext $role): array
    {
        if ($role->role !== Role::Seller || ! $this->features->enabled('module.sellers', $user)) {
            return [];
        }

        $ids = array_values(Seller::query()->where(['user_id' => $user->id, 'status' => 'active'])->limit(20)->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->all());
        $live = array_values(array_filter($this->homes->of($ids), fn (SoldHome $one): bool => $one->isLive));

        if ($live === []) {
            return [];
        }

        $first = $live[0];
        $now = $this->numbers->now($first->id);
        $days = $this->views->days($first->id, 28);

        return [
            new Panel('People who looked at your home', 'columns', Panel::days($days), note: 'last 28 days', action: 'Sell my home', href: '/sell', order: 10),
            new Panel('How far buyers came', 'bars', [['label' => 'Looked in 7 days', 'value' => $now['people']], ['label' => 'Saved it', 'value' => $now['saves']], ['label' => 'Asked', 'value' => $now['all']], ['label' => 'Booked a visit', 'value' => $now['booked']], ['label' => 'Came', 'value' => $now['came']]], note: Str::before($first->address, ','), order: 11),
        ];
    }
}
