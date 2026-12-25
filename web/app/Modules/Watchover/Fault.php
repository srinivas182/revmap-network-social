<?php

declare(strict_types=1);

namespace App\Modules\Watchover;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $print
 * @property string $place
 * @property string $title
 * @property string|null $page
 * @property list<string> $trace
 * @property string $version
 * @property int $times
 * @property int $people
 * @property int|null $idea_id
 * @property CarbonImmutable $first_at
 * @property CarbonImmutable $last_at
 */
final class Fault extends Model
{
    public const PLACES = ['server' => 'Server', 'job' => 'Work in the background', 'slow' => 'Slow page', 'browser' => 'In a browser', 'app' => 'In the phone app'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['trace' => 'array', 'first_at' => 'immutable_datetime', 'last_at' => 'immutable_datetime'];
    }
}
