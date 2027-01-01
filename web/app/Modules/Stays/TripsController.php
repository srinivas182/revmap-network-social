<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Container\Attributes\CurrentUser;
use Inertia\Inertia;
use Inertia\Response;

/** The first page of a guest. */
final class TripsController
{
    public function __invoke(#[CurrentUser] User $user, CurrentRole $roles): Response
    {
        $new = Stay::query()->with('photos')->where('status', 'live')->orderByDesc('live_at')->limit(12)->get();

        return Inertia::render('stays/trips', [
            'firstName' => $user->firstName(),
            'stays' => $new->map(fn (Stay $one): array => ['id' => $one->id, 'slug' => $one->slug, 'name' => $one->name(), 'place' => "{$one->suburb} {$one->state}", 'photo' => $one->photos->first()?->url('l'), 'price' => Price::from($one), 'guests' => $one->guests, 'bedrooms' => $one->bedrooms])->values(),
            'isHost' => array_filter($roles->all($user), fn ($one): bool => $one->role === Role::Host) !== [],
        ]);
    }
}
