<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $agency_id
 * @property int|null $user_id
 * @property string|null $collect_from
 * @property array{way: string, host: string, port: int, user: string, password: string, folder: string, print: string|null}|null $ftp
 * @property CarbonImmutable|null $collected_at
 * @property string|null $collected_hash
 * @property string|null $collect_problem
 * @property int $collect_fails
 * @property string|null $box_user
 * @property string|null $box_password
 * @property CarbonImmutable|null $box_login_at
 * @property string|null $paused_by
 * @property Crm $crm
 * @property string $code
 * @property string|null $named which one "Another CRM" is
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
 * @property CarbonImmutable|null $held_at
 * @property CarbonImmutable $created_at
 */
final class Connection extends Model
{
    protected $table = 'feed_connections';

    protected $guarded = [];

    protected $attributes = ['named' => null, 'is_on' => true, 'token_hash' => null, 'last_received_at' => null, 'last_applied_at' => null, 'token' => null, 'first_received_at' => null, 'asked_at' => null, 'ready_at' => null, 'account' => null, 'compared' => null, 'usual_hours' => null, 'alert' => null, 'alert_at' => null, 'user_id' => null, 'collect_from' => null, 'ftp' => null, 'collected_at' => null, 'collected_hash' => null, 'collect_problem' => null, 'collect_fails' => 0, 'paused_by' => null, 'box_user' => null, 'box_password' => null, 'box_login_at' => null];

    protected $hidden = ['token', 'collect_from', 'ftp', 'box_password'];

    protected function casts(): array
    {
        return [
            'crm' => Crm::class, 'token' => 'encrypted', 'collect_from' => 'encrypted', 'ftp' => 'encrypted:array', 'collected_at' => 'immutable_datetime', 'box_login_at' => 'immutable_datetime', 'compared' => 'array', 'first_received_at' => 'immutable_datetime', 'asked_at' => 'immutable_datetime', 'ready_at' => 'immutable_datetime', 'alert_at' => 'immutable_datetime', 'held_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
            'is_on' => 'boolean', 'last_received_at' => 'immutable_datetime', 'last_applied_at' => 'immutable_datetime',
        ];
    }

    /** We go and look, instead of waiting for the CRM to send. */
    public function isCollected(): bool
    {
        return $this->collect_from !== null || $this->ftp !== null;
    }

    public function collectsFrom(): ?string
    {
        return $this->ftp['host'] ?? ($this->collect_from === null ? null : (string) parse_url($this->collect_from, PHP_URL_HOST));
    }

    /** What the agency calls it. */
    public function label(): string
    {
        return $this->named ?? $this->crm->label();
    }

    /** The name that homes from this link carry. */
    public function source(): string
    {
        return "feed:{$this->id}";
    }

    /** Homes that waited behind this link now follow another one. */
    public function pause(string $by): void
    {
        $this->update(['is_on' => false, 'paused_by' => $by, 'alert' => null, 'alert_at' => null]);
        $others = self::query()->where('agency_id', $this->agency_id)->whereKeyNot($this->id)->where('is_on', true)->pluck('id');
        Item::query()->whereIn('id', Item::query()->toBase()->selectRaw('max(id)')->whereIn('connection_id', $others)->where('status', '!=', 'nobody')->groupBy('connection_id', 'external_id'))->where('status', 'twin')->update(['status' => 'waiting', 'tries' => 0]);
        $others->each(fn (int $id) => RunLane::dispatch($id));
    }

    /** Looks for news now, whichever way this link works. */
    public function look(): void
    {
        SoldlyAccount::query()->whereKey($this->id)->exists() ? PullSoldly::dispatch($this->id) : ($this->isCollected() && Collect::dispatch($this->id));
    }

    public function resume(): void
    {
        $this->update(['is_on' => true, 'paused_by' => null, 'collect_fails' => 0, 'collected_hash' => null]);
        RunLane::dispatch($this->id);
        $this->look();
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
