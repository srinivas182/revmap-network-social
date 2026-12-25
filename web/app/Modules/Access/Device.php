<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * @property string $id
 * @property int $user_id
 * @property string $name
 * @property string|null $ip_address
 * @property string|null $token_hash
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable|null $trusted_until
 * @property string|null $country
 * @property string|null $question_hash
 * @property CarbonImmutable|null $asked_at
 * @property string|null $answer yes or no to "Was this you?"
 * @property CarbonImmutable $created_at
 */
final class Device extends Model
{
    use HasUlids;

    protected $table = 'signed_in_devices';

    protected $guarded = [];

    protected $hidden = ['token_hash', 'question_hash'];

    protected $attributes = ['token_hash' => null, 'ended_at' => null, 'trusted_until' => null, 'country' => null, 'question_hash' => null, 'asked_at' => null, 'answer' => null];

    protected function casts(): array
    {
        return ['last_seen_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime', 'trusted_until' => 'immutable_datetime', 'asked_at' => 'immutable_datetime'];
    }

    /** A browser this person signed in with before. The cookie is sealed, so nobody can make one. */
    public static function known(User $user, Request $request): ?self
    {
        $id = $request->cookie(Devices::COOKIE);

        return is_string($id) ? self::query()->where('user_id', $user->id)->whereKey($id)->where(fn ($query) => $query->whereNull('answer')->orWhere('answer', 'yes'))->first() : null;
    }

    public function isTrusted(): bool
    {
        return $this->trusted_until !== null && $this->trusted_until->isFuture() && $this->answer !== 'no';
    }
}
