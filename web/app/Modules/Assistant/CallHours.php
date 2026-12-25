<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use Illuminate\Database\Eloquent\Model;

/**
 * When someone takes calls that Ask SRE books.
 *
 * @property int $user_id
 * @property bool $is_on
 * @property array<int|string, array{string, string}> $days ISO day of the week => from, to
 * @property string $state
 */
final class CallHours extends Model
{
    public const USUAL = [1 => ['09:00', '18:00'], 2 => ['09:00', '18:00'], 3 => ['09:00', '18:00'], 4 => ['09:00', '18:00'], 5 => ['09:00', '18:00'], 6 => ['09:00', '13:00']];

    public const STATES = ['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

    public $incrementing = false;

    protected $table = 'assistant_hours';

    protected $primaryKey = 'user_id';

    protected $guarded = [];

    protected $attributes = ['is_on' => true, 'state' => 'VIC'];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'days' => 'array'];
    }

    public static function of(int $user): self
    {
        return self::query()->whereKey($user)->first() ?? new self(['user_id' => $user, 'days' => self::USUAL]);
    }
}
