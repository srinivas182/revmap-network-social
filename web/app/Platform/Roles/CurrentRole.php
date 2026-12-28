<?php

declare(strict_types=1);

namespace App\Platform\Roles;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Finds the role in use. What it reads is kept on the request, never longer. */
final class CurrentRole
{
    private const KEY = 'role';

    private const TRY = 'role.try';

    public function __construct(private readonly RoleSource $source, private readonly Container $container) {}

    /** @return list<RoleContext> */
    public function all(User $user): array
    {
        $request = $this->request();
        $known = $request->attributes->get(self::KEY, []);

        if (! isset($known[$user->id])) {
            $known[$user->id] = $this->source->all($user);
            $request->attributes->set(self::KEY, $known);
        }

        return $known[$user->id];
    }

    public function get(): ?RoleContext
    {
        $request = $this->request();
        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        $all = $this->all($user);
        $try = $request->attributes->get(self::TRY);

        if ($try instanceof RoleContext) {
            return $try;
        }

        $chosen = $request->hasSession() ? $request->session()->get(self::KEY) : null;

        foreach ([$chosen, $user->last_role] as $id) {
            foreach ($all as $context) {
                if ($id !== null && $context->id === $id && ! $context->isStopped()) {
                    return $context;
                }
            }
        }

        // A role that SRE paused is used only when there is no other: then its pages say so.
        return array_values(array_filter($all, fn (RoleContext $one): bool => ! $one->isStopped()))[0] ?? $all[0] ?? null;
    }

    /**
     * Does something as another role of the same person, and keeps nothing of it.
     *
     * @template T
     *
     * @param  callable(): T  $do
     * @return T
     */
    public function as(RoleContext $role, callable $do): mixed
    {
        $request = $this->request();
        $before = $request->attributes->get(self::TRY);
        $request->attributes->set(self::TRY, $role);

        try {
            return $do();
        } finally {
            $request->attributes->set(self::TRY, $before);
        }
    }

    public function switchTo(User $user, string $id): RoleContext
    {
        $this->refresh();

        foreach ($this->all($user) as $context) {
            if ($context->id === $id) {
                if ($context->isStopped()) {
                    throw ValidationException::withMessages(['id' => RoleContext::STOPPED_WORDS]);
                }

                $this->request()->session()->put(self::KEY, $id);
                $user->forceFill(['last_role' => $id])->save();

                return $context;
            }
        }

        throw new AuthorizationException('That role is not on this account.');
    }

    /** Read again after roles change in the same request. */
    public function refresh(): void
    {
        $this->request()->attributes->remove(self::KEY);
    }

    private function request(): Request
    {
        return $this->container->make('request');
    }
}
