<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Modules\Menu;
use App\Platform\Overview\Waiting;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\RoleContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private readonly Menu $pages,
        private readonly Features $features,
        private readonly CurrentRole $current,
        private readonly Waiting $waiting,
    ) {}

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;
        $role = $user === null || $request->isMethod('GET') ? null : $this->current->get();
        $user === null || $role === null || Waiting::forget($user, $role);

        return [
            ...parent::share($request),
            'auth' => ['user' => $user === null ? null : ['name' => $user->name, 'email' => $user->email]],
            'site' => fn (): bool => $this->features->enabled('site.public', $user),
            'hasStays' => fn (): bool => $this->features->enabled('module.stays', $user),
            'prices' => fn (): bool => $this->features->enabled('billing.on', $user),
            'leads' => fn (): bool => $this->features->enabled('leads.on', $user),
            'flash' => ['message' => fn () => $request->session()->get('message'), 'tone' => fn () => $request->session()->get('tone'), 'live' => fn () => $request->session()->get('live')],
            'menu' => fn (): array => $user === null ? [] : $this->menu($user),
            'todo' => fn (): object => (object) ($user === null || ($role = $this->current->get()) === null ? [] : $this->waiting->of($user, $role, array_column($this->menu($user), 'href'))),
            'myRole' => fn (): ?array => $user === null ? null : $this->describe($this->current->get()),
            'myRoles' => fn (): array => $user === null ? [] : array_map($this->describe(...), $this->current->all($user)),
        ];
    }

    /** @return array<string, mixed>|null */
    private function describe(?RoleContext $role): ?array
    {
        return $role === null ? null : [
            'id' => $role->id,
            'key' => $role->role->value,
            'label' => $role->label(),
            'agency' => $role->agencyName,
            'status' => $role->status,
            'approved' => $role->approved,
        ];
    }

    /** @return list<array{label: string, href: string, icon: string}> */
    private function menu(User $user): array
    {
        return array_map(fn ($item): array => [
            'label' => $item->label, 'href' => $item->href, 'icon' => $item->icon,
        ], $this->pages->of($user, $this->current->get()));
    }
}
