<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $connection_id
 * @property int|null $user_id who connected it
 * @property string $remote_id
 * @property string|null $name
 * @property string $token
 * @property CarbonImmutable $token_ends_at
 * @property string $refresh
 * @property string|null $cursor
 * @property string $state
 * @property int $tries
 * @property CarbonImmutable $next_at
 * @property CarbonImmutable|null $good_at
 * @property CarbonImmutable|null $full_at
 * @property CarbonImmutable|null $told_at
 */
final class SoldlyAccount extends Model
{
    public const ENDED = 'Your Soldly connection has ended. Please connect it again.';

    protected $table = 'feed_soldly_accounts';

    protected $primaryKey = 'connection_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $attributes = ['state' => 'ok', 'tries' => 0, 'cursor' => null, 'good_at' => null, 'full_at' => null, 'told_at' => null];

    protected $hidden = ['token', 'refresh'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'refresh' => 'encrypted', 'token_ends_at' => 'immutable_datetime', 'next_at' => 'immutable_datetime', 'good_at' => 'immutable_datetime', 'full_at' => 'immutable_datetime', 'told_at' => 'immutable_datetime'];
    }

    /** Homes stay. We only stop asking, and forget the keys. */
    public function end(): void
    {
        $this->update(['state' => 'ended', 'token' => '', 'refresh' => '']);
        Connection::query()->whereKey($this->connection_id)->update(['collect_problem' => self::ENDED]);
    }
}
