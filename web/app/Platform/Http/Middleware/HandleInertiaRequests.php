<?php

declare(strict_types=1);

namespace App\Platform\Http\Middleware;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private readonly ModuleRegistry $modules,
        private readonly Features $features,
    ) {}

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'auth' => ['user' => $user instanceof User ? ['name' => $user->name, 'email' => $user->email] : null],
            'flash' => ['message' => fn () => $request->session()->get('message')],
            'menu' => fn (): array => $user instanceof User && $user->is_staff ? $this->menu($user) : [],
        ];
    }

    /** @return list<array{label: string, href: string, icon: string}> */
    private function menu(User $user): array
    {
        $items = [];

        foreach ($this->modules->all() as $module) {
            if ($module->isCore() || $this->features->enabled($module->switchKey(), $user)) {
                array_push($items, ...$module->menu());
            }
        }

        usort($items, fn ($a, $b): int => $a->order <=> $b->order);

        return array_map(fn ($item): array => [
            'label' => $item->label, 'href' => $item->href, 'icon' => $item->icon,
        ], $items);
    }
}
