<?php

declare(strict_types=1);

namespace App\Modules\Access;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property int $user_id
 * @property string $name
 * @property string|null $ip_address
 * @property string|null $token_hash
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $ended_at
 */
final class Device extends Model
{
    use HasUlids;

    protected $table = 'signed_in_devices';

    protected $guarded = [];

    protected $hidden = ['token_hash'];

    protected $attributes = ['token_hash' => null, 'ended_at' => null];

    protected function casts(): array
    {
        return ['last_seen_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }
}
