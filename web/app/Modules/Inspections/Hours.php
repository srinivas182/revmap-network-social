<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * When an agent shows a home alone.
 *
 * @property int $user_id
 * @property bool $is_on
 * @property array<int|string, array{string, string}> $days ISO day of the week => from, to
 * @property int $minutes
 * @property int $notice_hours
 */
final class Hours extends Model
{
    public const USUAL = [1 => ['09:00', '17:00'], 2 => ['09:00', '17:00'], 3 => ['09:00', '17:00'], 4 => ['09:00', '17:00'], 5 => ['09:00', '17:00'], 6 => ['09:00', '13:00']];

    private const AHEAD = 14;

    public $incrementing = false;

    protected $table = 'visit_hours';

    protected $primaryKey = 'user_id';

    protected $guarded = [];

    protected $attributes = ['is_on' => false, 'minutes' => 30, 'notice_hours' => 24];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'days' => 'array', 'minutes' => 'integer', 'notice_hours' => 'integer'];
    }

    public static function of(int $user): self
    {
        return self::query()->whereKey($user)->first() ?? new self(['user_id' => $user, 'days' => self::USUAL]);
    }

    /**
     * Free starts in the next two weeks, by the clock of the home.
     *
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $busy
     * @return list<CarbonImmutable>
     */
    public function free(string $zone, array $busy): array
    {
        $soonest = CarbonImmutable::now()->addHours($this->notice_hours);
        $free = [];

        for ($ahead = 0; $ahead <= self::AHEAD; $ahead++) {
            $day = CarbonImmutable::now($zone)->startOfDay()->addDays($ahead);
            $hours = $this->days[$day->isoWeekday()] ?? null;

            if ($hours === null) {
                continue;
            }

            $last = $day->setTimeFromTimeString($hours[1])->subMinutes($this->minutes);

            for ($at = $day->setTimeFromTimeString($hours[0]); $at->lte($last); $at = $at->addMinutes($this->minutes)) {
                $end = $at->addMinutes($this->minutes);
                $taken = array_filter($busy, fn (array $one): bool => $one[0]->lt($end) && $one[1]->gt($at));
                $at->gte($soonest) && $taken === [] && $free[] = $at->utc();
            }
        }

        return $free;
    }
}
