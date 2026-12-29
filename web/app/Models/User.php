<?php

declare(strict_types=1);

namespace App\Models;

use App\Platform\Features\FeatureSubject;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\PasskeyAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $password
 * @property string|null $phone
 * @property CarbonImmutable|null $phone_verified_at
 * @property bool $two_step
 * @property bool $is_staff
 * @property bool $is_pilot
 * @property bool $is_group an account of a community group; nobody signs in to it
 * @property string|null $last_role
 * @property list<string>|null $staff_areas
 * @property string|null $share_code
 * @property int|null $introduced_by
 * @property CarbonImmutable|null $last_seen_at
 * @property CarbonImmutable|null $suspended_at
 * @property CarbonImmutable|null $closes_at
 * @property CarbonImmutable|null $locked_at after "No, not me", until a new sign-in with a code by email
 * @property CarbonImmutable $created_at
 */
final class User extends Authenticatable implements FeatureSubject, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable;

    /** Staff, pilot and suspended flags are never filled from a form. */
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = [
        'is_staff' => false, 'is_pilot' => false, 'is_group' => false, 'two_step' => false, 'phone' => null, 'phone_verified_at' => null, 'password' => null,
        'last_role' => null, 'staff_areas' => null, 'share_code' => null, 'introduced_by' => null, 'last_seen_at' => null, 'suspended_at' => null, 'closes_at' => null, 'locked_at' => null,
    ];

    protected static function booted(): void
    {
        self::creating(function (self $user): void {
            $user->share_code ??= Str::upper(Str::random(8));
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'suspended_at' => 'immutable_datetime',
            'closes_at' => 'immutable_datetime',
            'locked_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'password' => 'hashed',
            'is_staff' => 'boolean',
            'is_pilot' => 'boolean',
            'is_group' => 'boolean',
            'two_step' => 'boolean',
            'staff_areas' => 'array',
        ];
    }

    /** The member with this member code, or with this mobile that they proved. */
    public static function ofMember(string $typed): ?self
    {
        $plain = Str::upper((string) preg_replace('/[^A-Za-z0-9]/', '', $typed));
        $mobile = preg_match('/^(?:61|0)?(4\d{8})$/', $plain, $part) === 1 ? $part[1] : null;

        return self::query()->where('is_staff', false)->whereNull('closes_at')->whereNull('suspended_at')
            ->when($mobile === null, fn (Builder $query) => $query->where('share_code', $plain), fn (Builder $query) => $query->whereNotNull('phone_verified_at')->whereRaw("right(regexp_replace(phone, '[^0-9]', '', 'g'), 9) = ?", [$mobile]))->first();
    }

    public function firstName(): string
    {
        return Str::before($this->name, ' ');
    }

    public function isTeam(): bool
    {
        return $this->is_staff;
    }

    public function isPilot(): bool
    {
        return $this->is_pilot;
    }

    /**
     * Without the empty numbers of people who left.
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function stillHere(Builder $query): void
    {
        $query->whereNotLike('email', '%@closed.invalid');
    }
}
