<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A picture with a link that SRE puts on the site itself.
 *
 * @property int $id
 * @property string $business
 * @property string $title what the picture says, for people who cannot see it
 * @property string $link
 * @property list<string> $places
 * @property array{place: string, path: string, width: int, height: int}|null $picture
 * @property CarbonImmutable|null $starts_on
 * @property CarbonImmutable|null $ends_on
 * @property bool $is_on
 * @property int $position the lowest number shows first
 */
final class Banner extends Model
{
    protected $guarded = [];

    protected $attributes = ['picture' => null, 'starts_on' => null, 'ends_on' => null, 'is_on' => true, 'position' => 0];

    protected function casts(): array
    {
        return ['places' => 'array', 'picture' => 'array', 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date', 'is_on' => 'boolean', 'position' => 'integer'];
    }

    /** @return Builder<Banner> what visitors see today, in the order that SRE chose */
    public static function showing(): Builder
    {
        return self::query()->where('is_on', true)->whereNotNull('picture')
            ->where(fn (Builder $any) => $any->whereNull('starts_on')->orWhere('starts_on', '<=', today()))
            ->where(fn (Builder $any) => $any->whereNull('ends_on')->orWhere('ends_on', '>=', today()))
            ->orderBy('position')->orderBy('id');
    }

    public function state(): string
    {
        return match (true) {
            ! $this->is_on => 'off', $this->ends_on?->lt(today()) === true => 'ended', $this->starts_on?->gt(today()) === true => 'planned', default => 'live',
        };
    }
}
