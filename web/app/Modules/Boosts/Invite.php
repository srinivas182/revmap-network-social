<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A member shows one home to one person.
 *
 * @property int $id
 * @property int $listing_id
 * @property int $invited_by
 * @property string $email
 * @property string $token
 * @property int|null $user_id
 * @property CarbonImmutable|null $accepted_at
 * @property bool $is_first the first yes of this person for this home; that member brought them
 * @property CarbonImmutable $created_at
 */
final class Invite extends Model
{
    /** So nobody gets around a membership with one invitation after the other. */
    public const HOMES = 3;

    public const A_DAY = 10;

    protected $table = 'early_invites';

    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'accepted_at' => null, 'is_first' => false];

    protected function casts(): array
    {
        return ['accepted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'is_first' => 'boolean'];
    }

    /** @return list<int> homes that this person opened as somebody's guest */
    public static function homesOf(int $userId): array
    {
        return array_values(self::query()->where('user_id', $userId)->whereNotNull('accepted_at')->distinct()->pluck('listing_id')->map(fn (mixed $id): int => (int) $id)->all());
    }
}
