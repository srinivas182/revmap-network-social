<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $agency_id
 * @property string $crm
 * @property string $code
 * @property string|null $token_hash
 * @property bool $is_on
 * @property CarbonImmutable|null $last_received_at
 * @property CarbonImmutable|null $last_applied_at
 */
final class Connection extends Model
{
    public const CRMS = ['eagle' => 'Eagle (MRI)', 'vault' => 'MRI Vault', 'rex' => 'Rex', 'reapit' => 'Reapit', 'other' => 'Another CRM'];

    protected $table = 'feed_connections';

    protected $guarded = [];

    protected $attributes = ['is_on' => true, 'token_hash' => null, 'last_received_at' => null, 'last_applied_at' => null];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'last_received_at' => 'immutable_datetime', 'last_applied_at' => 'immutable_datetime'];
    }
}
