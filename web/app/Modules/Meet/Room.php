<?php

declare(strict_types=1);

namespace App\Modules\Meet;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $key
 * @property string $token
 * @property int|null $user_id
 * @property string $about
 * @property string|null $guest
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $zone
 * @property bool $is_on
 * @property string|null $service
 * @property string|null $link
 * @property string|null $host
 * @property string|null $outside_id
 * @property CarbonImmutable|null $guest_at
 * @property CarbonImmutable|null $host_at
 */
final class Room extends Model
{
    private const EARLY = 15;

    private const LATE = 60;

    protected $table = 'meet_rooms';

    protected $guarded = [];

    protected $hidden = ['token', 'link'];

    protected $attributes = ['is_on' => true];

    protected function casts(): array
    {
        // The address of a room lets anyone in, so it is kept like a password.
        return ['is_on' => 'boolean', 'link' => 'encrypted', ...array_fill_keys(['starts_at', 'ends_at', 'guest_at', 'host_at'], 'immutable_datetime')];
    }

    public function page(): string
    {
        return url("/meet/{$this->token}");
    }

    /** early, open, over or off */
    public function state(): string
    {
        return match (true) {
            ! $this->is_on => 'off',
            now()->lt($this->starts_at->subMinutes(self::EARLY)) => 'early',
            now()->gt($this->ends_at->addMinutes(self::LATE)) => 'over',
            default => 'open',
        };
    }
}
