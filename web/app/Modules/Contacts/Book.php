<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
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

/** The people of an agency, or of someone who works alone. */
final readonly class Book
{
    /** In one book. */
    public const MOST = 50000;

    /** How long someone from a lead stays after the last note. */
    public const MONTHS = 24;

    /** For these it is work, so the owner of an agency decides who may see people. Everyone else has a book of their own. */
    private const WORK = [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager, Role::BuyersAgent, Role::Advertiser];

    public function __construct(private ModuleRegistry $modules, private Container $container, private Features $features, private AgencyDirectory $directory) {}

    public static function mayUse(?RoleContext $role): bool
    {
        return $role !== null && $role->status === 'active' && $role->role !== Role::Admin && (! in_array($role->role, self::WORK, true) || $role->can(Permission::Leads));
    }

    public static function isWork(?RoleContext $role): bool
    {
        return $role !== null && in_array($role->role, self::WORK, true);
    }

    /** The owner and the office see everyone, and may bring in and take away many. */
    public static function runs(?RoleContext $role): bool
    {
        return $role !== null && ($role->agencyId === null || in_array($role->role, [Role::Agency, Role::Staff], true));
    }

    /** @return array{agency_id: int|null, user_id: int|null} whose book it is */
    public static function owner(User $user, ?RoleContext $role): array
    {
        return $role?->agencyId !== null ? ['agency_id' => $role->agencyId, 'user_id' => null] : ['agency_id' => null, 'user_id' => $user->id];
    }

    /** @return Builder<Contact> */
    public function of(User $user, ?RoleContext $role): Builder
    {
        return match (true) {
            ! self::mayUse($role) => Contact::query()->whereRaw('false'),
            $role?->agencyId === null => Contact::query()->where('user_id', $user->id),
            default => Contact::query()->where('agency_id', $role->agencyId)->when(! self::runs($role), fn (Builder $query) => $query->where('agent_id', $user->id)),
        };
    }

    /** @return Builder<Contact> everyone in the book, also those of a colleague */
    private function whole(User $user, ?RoleContext $role): Builder
    {
        return Contact::query()->where(self::owner($user, $role));
    }

    public function same(User $user, ?RoleContext $role, ?string $email, ?string $phone, ?int $not = null): ?Contact
    {
        $key = Contact::key($phone);

        return $email === null && $key === null ? null : $this->whole($user, $role)->when($not !== null, fn (Builder $query) => $query->whereKeyNot($not))
            ->where(fn (Builder $any) => $any->when($email !== null, fn (Builder $query) => $query->orWhere('email', $email))->when($key !== null, fn (Builder $query) => $query->orWhere('phone_key', $key)))->first();
    }

    /**
     * Brings many in at once. The CRM knows best: what it says now replaces what it said before. What it does not say stays, and a "no" to emails always stays.
     *
     * @param  list<array<string, mixed>>  $people
     * @param  string  $agree  what counts for someone about whom the file says nothing
     * @return array{new: int, changed: int, same: int, left: int}
     */
    public function addAll(User $user, ?RoleContext $role, array $people, string $source, string $agree): array
    {
        $owner = self::owner($user, $role);
        $team = $owner['agency_id'] === null ? [] : array_map(Str::lower(...), $this->directory->team($owner['agency_id']));

        return DB::transaction(function () use ($user, $role, $people, $source, $agree, $owner, $team): array {
            // Two presses at the same moment must not add everyone twice.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['contacts.'.implode('.', $owner)]);
            $sum = ['new' => 0, 'changed' => 0, 'same' => 0, 'left' => 0];
            [$mails, $phones, $numbers] = [[], [], []];

            foreach ($this->whole($user, $role)->lazyById(1000) as $one) {
                $one->email === null || $mails[$one->email] = $one;
                $one->phone_key === null || $phones[$one->phone_key] = $one;
                $one->external_id === null || $numbers[$one->external_id] = $one;
            }

            $room = self::MOST - $this->whole($user, $role)->count();

            foreach ($people as $row) {
                $key = Contact::key($row['phone'] ?? null);
                $there = $numbers[$row['external_id'] ?? ''] ?? $mails[$row['email'] ?? ''] ?? $phones[$key ?? ''] ?? null;
                $says = $row['agree'] ?? null;
                $agent = $this->agent($row['agent'] ?? null, $owner['agency_id'], $team) ?? (self::runs($role) && $owner['agency_id'] !== null ? null : $user->id);
                $note = $row['note'] ?? null;
                $data = array_filter(['phone_key' => $key, ...array_diff_key($row, ['agent' => 1, 'note' => 1, 'agree' => 1, 'tags' => 1])], fn (mixed $value): bool => $value !== null && $value !== '' && $value !== []);

                if ($there !== null) {
                    // An agent brings in their own people, and never changes one of a colleague.
                    if (! self::runs($role) && $there->agent_id !== $user->id) {
                        $sum['same']++;

                        continue;
                    }

                    $there->fill([...$data, 'tags' => self::tags([...$there->tags, ...($row['tags'] ?? [])], $data), ...($agent === null || $there->agent_id !== null ? [] : ['agent_id' => $agent])]);
                    $there->agree === 'no' || $there->agree = $says ?? ($there->agree === 'ask' ? $agree : $there->agree);
                    $there->isDirty() ? $sum['changed']++ : $sum['same']++;
                    $there->isDirty() && $there->save();

                    continue;
                }

                if ($sum['new'] >= $room) {
                    $sum['left']++;

                    continue;
                }

                $new = Contact::query()->create([...$owner, ...$data, 'agent_id' => $agent, 'tags' => self::tags($row['tags'] ?? [], $data), 'agree' => $says ?? $agree, 'source' => $source]);
                $note === null || DB::table('contact_notes')->insert(['contact_id' => $new->id, 'user_id' => $user->id, 'words' => $note, 'created_at' => now()]);
                $new->email === null || $mails[$new->email] = $new;
                $key === null || $phones[$key] = $new;
                $new->external_id === null || $numbers[$new->external_id] = $new;
                $sum['new']++;
            }

            return $sum;
        });
    }

    /**
     * @param  array<array-key, mixed>  $tags
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    public static function tags(array $tags, array $data = []): array
    {
        isset($data['bought_on']) && $tags[] = 'Past buyer';
        isset($data['sold_on']) && $tags[] = 'Past seller';
        $known = array_combine(array_map(Str::lower(...), Contact::TAGS), Contact::TAGS);
        $clean = array_filter(array_map(fn (mixed $one): string => mb_substr(trim((string) preg_replace('/[\p{C}\s]+/u', ' ', is_string($one) ? $one : '')), 0, 40), $tags));
        // "past buyers" and "Past Buyer" are the same tag.
        $named = array_map(fn (string $one): string => $known[Str::lower($one)] ?? $known[Str::singular(Str::lower($one))] ?? Str::ucfirst($one), $clean);

        return array_slice(array_values(array_unique($named)), 0, 20);
    }

    /** @param array<int, string> $team */
    private function agent(?string $said, ?int $agency, array $team): ?int
    {
        if ($said === null || $said === '' || $agency === null) {
            return null;
        }

        return str_contains($said, '@') ? $this->directory->agentByEmail($agency, Str::lower($said)) : (array_search(Str::lower(trim($said)), $team, true) ?: null);
    }

    /** @return list<Known> from leads and clients, who are not in the book yet */
    public function missing(User $user, ?RoleContext $role): array
    {
        if ($role === null || ! self::mayUse($role)) {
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

        $mine = $this->whole($user, $role)->toBase()->get(['email', 'phone_key']);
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

        return $this->of($user, $role)->when($words !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereLike('name', $like)->orWhereLike('email', Str::lower($like))->orWhereLike('company', $like)->orWhereLike('suburb', $like)->when(strlen($digits) >= 4 && strlen($digits) <= 12, fn (Builder $or) => $or->orWhereLike('phone_key', '%'.substr($digits, -9).'%'))));
    }
}
