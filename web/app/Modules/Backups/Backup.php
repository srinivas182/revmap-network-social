<?php

declare(strict_types=1);

namespace App\Modules\Backups;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $status running, done or failed
 * @property list<string> $disks
 * @property int|null $size
 * @property string|null $checksum
 * @property array<string, int>|null $row_counts
 * @property string|null $error
 * @property bool|null $verify_ok
 * @property string|null $verify_message
 * @property int|null $verify_seconds
 * @property CarbonImmutable|null $verified_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable $created_at
 */
final class Backup extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $attributes = [
        'size' => null, 'checksum' => null, 'row_counts' => null, 'error' => null, 'finished_at' => null,
        'verify_ok' => null, 'verify_message' => null, 'verify_seconds' => null, 'verified_at' => null,
    ];

    protected function casts(): array
    {
        return [
            'disks' => 'array',
            'row_counts' => 'array',
            'verify_ok' => 'boolean',
            'verified_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function file(): string
    {
        return "database/{$this->id}.sre-backup";
    }
}
