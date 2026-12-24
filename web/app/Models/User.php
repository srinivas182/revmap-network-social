<?php

declare(strict_types=1);

namespace App\Models;

use App\Platform\Features\FeatureSubject;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $is_staff
 * @property bool $is_pilot
 */
final class User extends Authenticatable implements FeatureSubject
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Staff and pilot flags are never filled from a form. */
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['is_staff' => false, 'is_pilot' => false];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_staff' => 'boolean',
            'is_pilot' => 'boolean',
        ];
    }

    public function isTeam(): bool
    {
        return $this->is_staff;
    }

    public function isPilot(): bool
    {
        return $this->is_pilot;
    }
}
