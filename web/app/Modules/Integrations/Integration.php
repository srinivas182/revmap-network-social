<?php

declare(strict_types=1);

namespace App\Modules\Integrations;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $service
 * @property array<string, string> $credentials stored encrypted
 * @property bool $is_on
 * @property bool|null $test_ok
 * @property string|null $test_message
 * @property Carbon|null $tested_at
 * @property string|null $note
 * @property Carbon $created_at
 */
final class Integration extends Model
{
    protected $primaryKey = 'service';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    protected $hidden = ['credentials'];

    protected $attributes = ['is_on' => false, 'test_ok' => null, 'test_message' => null, 'tested_at' => null, 'note' => null];

    protected function casts(): array
    {
        return [
            'credentials' => 'encrypted:array',
            'is_on' => 'boolean',
            'test_ok' => 'boolean',
            'tested_at' => 'datetime',
        ];
    }
}
