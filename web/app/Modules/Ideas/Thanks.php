<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thank-you to one person.
 *
 * @property int $id
 * @property int $idea_id
 * @property int $user_id
 * @property string $token
 * @property int $credits
 * @property string $message
 * @property CarbonImmutable $live_on
 * @property string $wall
 * @property string|null $name
 * @property CarbonImmutable|null $seen_at
 * @property-read User $user
 */
final class Thanks extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'idea_thanks';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['live_on' => 'immutable_date', 'seen_at' => 'immutable_datetime', 'credits' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Never what the idea was about.
     *
     * @return array{token: string, name: string, message: string, credits: int, on: string}
     */
    public function card(): array
    {
        return ['token' => $this->token, 'name' => (string) $this->name, 'message' => $this->message, 'credits' => $this->credits, 'on' => $this->live_on->toDateString()];
    }

    /** "Jo Citizen" or "Jo C.", as the person likes. */
    public static function named(User $user, bool $full): string
    {
        $parts = explode(' ', trim($user->name));

        return $full || count($parts) < 2 ? $user->name : $parts[0].' '.mb_substr((string) end($parts), 0, 1).'.';
    }
}
