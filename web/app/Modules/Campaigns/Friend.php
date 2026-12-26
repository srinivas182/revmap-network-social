<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $email
 * @property string $person
 * @property string $token
 * @property CarbonImmutable|null $said_yes_at
 * @property CarbonImmutable|null $said_no_at
 */
final class Friend extends Model
{
    /** Enough for family and close friends, and too few for a mailing. */
    public const MOST = 25;

    protected $table = 'campaign_friends';

    protected $guarded = [];

    protected $hidden = ['token', 'person'];

    protected function casts(): array
    {
        return ['email' => 'encrypted', 'said_yes_at' => 'immutable_datetime', 'said_no_at' => 'immutable_datetime'];
    }
}
