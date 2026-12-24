<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $agency_id
 * @property Crm $crm
 * @property string $code
 * @property string|null $token_hash
 * @property bool $is_on
 * @property CarbonImmutable|null $last_received_at
 * @property CarbonImmutable|null $last_applied_at
 * @property string|null $token
 * @property CarbonImmutable|null $first_received_at
 * @property CarbonImmutable|null $asked_at
 * @property CarbonImmutable|null $ready_at
 * @property string|null $account
 * @property array{at: string, state: string, missing: list<array{id: string, address: string}>, extra: list<array{id: string, address: string}>}|null $compared
 * @property int|null $usual_hours
 * @property string|null $alert
 * @property CarbonImmutable|null $alert_at
 * @property CarbonImmutable $created_at
 */
final class Connection extends Model
{
    protected $table = 'feed_connections';

    protected $guarded = [];

    protected $attributes = ['is_on' => true, 'token_hash' => null, 'last_received_at' => null, 'last_applied_at' => null, 'token' => null, 'first_received_at' => null, 'asked_at' => null, 'ready_at' => null, 'account' => null, 'compared' => null, 'usual_hours' => null, 'alert' => null, 'alert_at' => null];

    protected function casts(): array
    {
        return [
            'crm' => Crm::class, 'token' => 'encrypted', 'compared' => 'array', 'first_received_at' => 'immutable_datetime', 'asked_at' => 'immutable_datetime', 'ready_at' => 'immutable_datetime', 'alert_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
            'is_on' => 'boolean', 'last_received_at' => 'immutable_datetime', 'last_applied_at' => 'immutable_datetime',
        ];
    }

    /** Makes a new private link. The old one stops at once. */
    public function newLink(): string
    {
        $token = Str::random(48);
        $this->update(['token' => $token, 'token_hash' => hash('sha256', $token)]);

        return (string) $this->link();
    }

    public function link(): ?string
    {
        return $this->token === null ? null : url("/feeds/{$this->token}");
    }

    /** Easy to read aloud: no letters or numbers that look alike. */
    public static function newCode(): string
    {
        do {
            $code = 'SRE'.implode('', array_map(fn (): string => 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 30)], range(1, 5)));
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }
}
