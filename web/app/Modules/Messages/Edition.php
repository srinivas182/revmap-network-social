<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An email in the words of HQ.
 *
 * @property int $id
 * @property string|null $key
 * @property string $name
 * @property string $subject
 * @property list<array<string, mixed>> $blocks
 * @property array{subject: string, blocks: list<array<string, mixed>>}|null $was
 * @property bool $is_on
 * @property int|null $user_id
 * @property CarbonImmutable $updated_at
 */
final class Edition extends Model
{
    protected $table = 'letter_editions';

    protected $guarded = [];

    protected $attributes = ['key' => null, 'was' => null, 'is_on' => true, 'user_id' => null];

    protected function casts(): array
    {
        return ['blocks' => 'array', 'was' => 'array', 'is_on' => 'boolean', 'updated_at' => 'immutable_datetime'];
    }
}
