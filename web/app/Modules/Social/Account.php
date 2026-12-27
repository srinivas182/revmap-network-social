<?php

declare(strict_types=1);

namespace App\Modules\Social;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $place
 * @property string $external_id
 * @property string $name
 * @property string $token
 * @property CarbonImmutable|null $ends_at
 * @property CarbonImmutable|null $broken_at
 * @property CarbonImmutable $created_at
 */
final class Account extends Model
{
    public const PLACES = ['facebook' => 'Facebook Page', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn'];

    protected $table = 'social_accounts';

    protected $guarded = [];

    protected $hidden = ['token'];

    protected $attributes = ['ends_at' => null, 'broken_at' => null];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'ends_at' => 'immutable_datetime', 'broken_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function isBroken(): bool
    {
        return $this->broken_at !== null || ($this->ends_at !== null && $this->ends_at->isPast());
    }
}
