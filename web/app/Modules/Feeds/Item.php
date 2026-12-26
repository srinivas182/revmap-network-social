<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $message_id
 * @property int|null $connection_id
 * @property string $code
 * @property string $external_id
 * @property CarbonImmutable $modified_at
 * @property array{fields: array<string, mixed>, media: list<array{kind: string, url: string, version: string}>|null, visits: list<array{0: string, 1: string}>|null, questions?: list<array{kind: string, key: string, asked: string}>, hash: string} $payload
 * @property string $status
 * @property int $tries
 * @property string|null $error
 * @property int|null $listing_id
 * @property bool|null $is_risky
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $done_at
 */
final class Item extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'feed_items';

    protected $guarded = [];

    protected $attributes = ['tries' => 0, 'error' => null, 'listing_id' => null, 'done_at' => null, 'is_risky' => null];

    protected function casts(): array
    {
        return ['payload' => 'array', 'is_risky' => 'boolean', 'modified_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'done_at' => 'immutable_datetime'];
    }
}
