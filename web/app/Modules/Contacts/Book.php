<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Models\User;
use App\Platform\Features\Features;
use App\Platform\Known\Known;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Roles\Permission;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One address book: what a person added themselves, and what their agency shares. */
final readonly class Book
{
    /** In one book. */
    public const MOST = 10000;

    /** How long someone from a lead stays after the last note. */
    public const MONTHS = 24;

    public function __construct(private ModuleRegistry $modules, private Container $container, private Features $features) {}

    /** The agency whose shared people this person sees in the role they use now. */
    public static function agency(?RoleContext $role): ?int
    {
        return $role !== null && $role->agencyId !== null && $role->status === 'active' && $role->can(Permission::Leads) ? $role->agencyId : null;
    }

    /** @return Builder<Contact> */
    public function of(User $user, ?RoleContext $role): Builder
    {
        $agency = self::agency($role);

        return Contact::query()->where(fn (Builder $any) => $any->where(fn (Builder $own) => $own->where('user_id', $user->id)->whereNull('agency_id'))->when($agency !== null, fn (Builder $or) => $or->orWhere('agency_id', $agency)));
    }

    /** What the agency shares goes only by whoever added it, or by the office. */
    public static function mayRemove(Contact $one, User $user, ?RoleContext $role): bool
    {
        return $one->user_id === $user->id || ($one->agency_id !== null && $role?->agencyId === $one->agency_id && in_array($role->role, [Role::Agency, Role::Staff], true));
    }

    public function same(User $user, ?RoleContext $role, ?string $email, ?string $phone, ?int $not = null): ?Contact
    {
        $key = Contact::key($phone);

        return $email === null && $key === null ? null : $this->of($user, $role)->when($not !== null, fn (Builder $query) => $query->whereKeyNot($not))
            ->where(fn (Builder $any) => $any->when($email !== null, fn (Builder $query) => $query->orWhere('email', $email))->when($key !== null, fn (Builder $query) => $query->orWhere('phone_key', $key)))->first();
    }

    /**
     * Adds many at once. Who is there already is not added again: only what was missing is filled in, and nothing is overwritten.
     *
     * @param  list<array{name: string, email: string|null, phone: string|null, company: string|null, note: string|null, kind?: string, until?: mixed}>  $people
     * @return array{new: int, filled: int, same: int, left: int}
     */
    public function addAll(User $user, ?RoleContext $role, array $people, string $source, ?int $agency, string $kind): array
    {
        return DB::transaction(function () use ($user, $role, $people, $source, $agency, $kind): array {
            // Two presses at the same moment must not add everyone twice.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["contacts.{$user->id}"]);
            $sum = ['new' => 0, 'filled' => 0, 'same' => 0, 'left' => 0];
            [$mails, $phones] = [[], []];

            foreach ($this->of($user, $role)->get(['id', 'email', 'phone', 'phone_key', 'company']) as $one) {
                $one->email === null || $mails[$one->email] = $one;
                $one->phone_key === null || $phones[$one->phone_key] = $one;
            }

            $room = self::MOST - $this->of($user, $role)->count();

            foreach ($people as $one) {
                $key = Contact::key($one['phone']);
                $there = $mails[$one['email'] ?? ''] ?? $phones[$key ?? ''] ?? null;

                if ($there !== null) {
                    $more = array_filter(['email' => $there->email === null ? $one['email'] : null, 'phone' => $there->phone === null ? $one['phone'] : null, 'phone_key' => $there->phone === null ? $key : null, 'company' => $there->company === null ? $one['company'] : null], fn (?string $new): bool => $new !== null);
                    $more === [] ? $sum['same']++ : $sum['filled']++;
                    $more === [] || $there->update($more);

                    continue;
                }

                if ($sum['new'] >= $room) {
                    $sum['left']++;

                    continue;
                }

                $new = Contact::query()->create(['user_id' => $user->id, 'agency_id' => $agency, 'name' => $one['name'], 'email' => $one['email'], 'phone' => $one['phone'], 'phone_key' => $key, 'company' => $one['company'], 'kind' => $one['kind'] ?? $kind, 'source' => $source, 'until' => $one['until'] ?? null]);
                $one['note'] === null || DB::table('contact_notes')->insert(['contact_id' => $new->id, 'user_id' => $user->id, 'words' => $one['note'], 'created_at' => now()]);
                $new->email === null || $mails[$new->email] = $new;
                $key === null || $phones[$key] = $new;
                $sum['new']++;
            }

            return $sum;
        });
    }

    /** @return list<Known> from leads and clients, who are not in the book yet */
    public function missing(User $user, ?RoleContext $role): array
    {
        if ($role === null) {
            return [];
        }

        $all = [];

        foreach ($this->modules->all() as $module) {
            if ($module->known() !== null && ($module->isCore() || $this->features->enabled($module->switchKey(), $user))) {
                $all = [...$all, ...$this->container->make($module->known())->known($user, $role)];
            }
        }

        if ($all === []) {
            return [];
        }

        $mine = $this->of($user, $role)->get(['email', 'phone_key']);
        $there = array_flip([...$mine->pluck('email')->filter()->all(), ...$mine->pluck('phone_key')->filter()->all()]);
        $found = [];

        foreach ($all as $one) {
            $keys = array_filter([Contact::mail($one->email), Contact::key($one->phone)]);

            if ($keys === [] || array_filter($keys, fn (string $key): bool => isset($there[$key])) !== [] || ($one->until !== null && $one->until->isPast())) {
                continue;
            }

            $there += array_flip($keys);
            $found[] = $one;
        }

        return $found;
    }

    /** @return Builder<Contact> */
    public function search(User $user, ?RoleContext $role, string $words): Builder
    {
        $words = trim($words);
        $like = '%'.addcslashes($words, '%_\\').'%';
        $digits = ltrim((string) preg_replace('/\D/', '', $words), '0');

        return $this->of($user, $role)->when($words !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereLike('name', $like)->orWhereLike('email', Str::lower($like))->orWhereLike('company', $like)->when(strlen($digits) >= 4 && strlen($digits) <= 12, fn (Builder $or) => $or->orWhereLike('phone_key', '%'.substr($digits, -9).'%'))));
    }
}
