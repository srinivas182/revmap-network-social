<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Modules\Messages\Contracts\AlertKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * How a person wants to hear from us.
 *
 * @property int $user_id
 * @property array<string, bool> $email
 * @property array<string, bool> $text
 * @property array<string, bool> $push
 * @property string $quiet_from
 * @property string $quiet_to
 * @property bool $quiet_emails
 * @property string $zone
 */
final class Choices extends Model
{
    public const ZONES = ['Australia/Melbourne' => 'Melbourne, Sydney, Hobart', 'Australia/Brisbane' => 'Brisbane', 'Australia/Adelaide' => 'Adelaide', 'Australia/Darwin' => 'Darwin', 'Australia/Perth' => 'Perth'];

    public $incrementing = false;

    protected $table = 'alert_choices';

    protected $primaryKey = 'user_id';

    protected $guarded = [];

    protected $attributes = ['email' => '{}', 'text' => '{}', 'push' => '{}', 'quiet_from' => '21:00', 'quiet_to' => '07:00', 'quiet_emails' => false, 'zone' => 'Australia/Melbourne'];

    protected function casts(): array
    {
        return ['email' => 'array', 'text' => 'array', 'push' => 'array', 'quiet_emails' => 'boolean'];
    }

    public static function of(int $user): self
    {
        return self::query()->whereKey($user)->first() ?? new self(['user_id' => $user]);
    }

    public function wantsEmail(AlertKind $kind): bool
    {
        return $this->email[$kind->value] ?? $kind->isAskedFor();
    }

    public function wantsText(AlertKind $kind): bool
    {
        return $this->text[$kind->value] ?? $kind->textByDefault();
    }

    public function wantsPush(AlertKind $kind): bool
    {
        return $this->push[$kind->value] ?? $kind->isAskedFor();
    }

    /** The end of the quiet hours, when this moment is inside them. */
    public function quietUntil(CarbonImmutable $at): ?CarbonImmutable
    {
        if ($this->quiet_from === $this->quiet_to) {
            return null;
        }

        $here = $at->setTimezone($this->zone);
        $start = $here->setTimeFromTimeString($this->quiet_from);
        $end = $here->setTimeFromTimeString($this->quiet_to);

        return match (true) {
            $start->lt($end) => $here->gte($start) && $here->lt($end) ? $end->utc() : null,
            $here->lt($end) => $end->utc(),
            $here->gte($start) => $end->addDay()->utc(),
            default => null,
        };
    }
}
