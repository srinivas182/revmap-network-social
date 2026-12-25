<?php

declare(strict_types=1);

namespace App\Modules\Market;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One official file.
 *
 * @property int $id
 * @property string $what
 * @property string|null $kind
 * @property string $state
 * @property string $publisher
 * @property string $licence
 * @property string $link
 * @property string $name
 * @property string $status
 * @property string|null $problem
 * @property int $rows
 * @property int $skipped
 * @property CarbonImmutable|null $first_on
 * @property CarbonImmutable|null $last_on
 * @property CarbonImmutable $created_at
 */
final class Load extends Model
{
    protected $table = 'market_files';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['first_on' => 'immutable_date', 'last_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    /** @return array{name: string, link: string, licence: string, until: string|null, loaded: string} */
    public function credit(): array
    {
        return ['name' => $this->publisher, 'link' => $this->link, 'licence' => $this->licence, 'until' => $this->last_on?->toDateString(), 'loaded' => $this->created_at->setTimezone('Australia/Melbourne')->toDateString()];
    }
}
