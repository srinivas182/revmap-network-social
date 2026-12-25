<?php

declare(strict_types=1);

namespace App\Modules\Boosts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone the agent or the seller lets in, for one home.
 *
 * @property int $id
 * @property int $listing_id
 * @property string $email
 * @property int|null $user_id
 * @property string $token
 * @property int|null $invited_by
 * @property CarbonImmutable|null $opened_at
 */
final class Guest extends Model
{
    protected $table = 'early_guests';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['opened_at' => 'immutable_datetime'];
    }
}
