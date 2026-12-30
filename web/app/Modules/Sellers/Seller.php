<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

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

    /**
     * Invitations that wait for this person. Only for an email that they have shown to be theirs.
     *
     * @return Collection<int, self>
     */
    public static function waitingFor(User $user): Collection
    {
        return $user->email_verified_at === null ? new Collection : self::query()->where(['status' => 'invited', 'email' => Str::lower($user->email)])->whereNotNull('token')->where('created_at', '>', now()->subDays(30))->orderByDesc('id')->limit(6)->get();
    }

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
