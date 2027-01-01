<?php

declare(strict_types=1);

namespace App\Modules\Records;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * A card from Soldly that waits for its owner.
 *
 * @property int $id
 * @property string $remote_id
 * @property string $token_hash
 * @property string $email
 * @property array<string, mixed> $payload
 * @property list<array{room: int|null, path: string}> $photos
 * @property CarbonImmutable $ends_at
 */
final class Arrival extends Model
{
    public const DAYS = 30;

    public const MOST_PHOTOS = 60;

    public const UPDATED_AT = null;

    protected $table = 'record_arrivals';

    protected $guarded = [];

    protected $attributes = ['photos' => '[]'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'photos' => 'array', 'ends_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        self::deleted(fn (self $one) => Storage::disk('local')->deleteDirectory($one->folder()));
    }

    public function folder(): string
    {
        return "home-records/arrivals/{$this->id}";
    }
}
