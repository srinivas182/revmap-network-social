<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone who may follow a home as its seller.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $user_id
 * @property string|null $email
 * @property string|null $token
 * @property string $status
 * @property int|null $invited_by
 * @property bool $wants_report
 * @property bool $is_to_pay
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
final class Seller extends Model
{
    protected $table = 'home_sellers';

    protected $guarded = [];

    protected $attributes = ['user_id' => null, 'email' => null, 'token' => null, 'invited_by' => null, 'wants_report' => true, 'is_to_pay' => false];

    protected function casts(): array
    {
        return ['wants_report' => 'boolean', 'is_to_pay' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
