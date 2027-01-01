<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Net\OutsideFile;
use App\Platform\Net\RefusedFile;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

/** Reads one calendar of another site. When it does not answer, the nights we know stay taken. */
final class ReadCalendar implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $calendarId) {}

    public function uniqueId(): string
    {
        return (string) $this->calendarId;
    }

    public function handle(OutsideFile $files, Notifier $notifier): void
    {
        $calendar = Calendar::query()->with('stay.user')->find($this->calendarId);

        if ($calendar === null) {
            return;
        }

        try {
            $this->keep($calendar, Ics::read($files->fetch($calendar->url, 2 * 1024 * 1024)));
        } catch (Throwable $problem) {
            // Never the message of the problem itself: it can hold the secret address.
            $words = match (true) {
                $problem instanceof InvalidArgumentException => $problem->getMessage(),
                $problem instanceof RefusedFile => 'The other site does not give us this calendar. Copy the link there again.',
                default => 'The other site did not answer.',
            };
            $calendar->update(['failed_at' => $calendar->failed_at ?? now(), 'problem' => $words]);
            $this->tell($calendar, $notifier);
        }
    }

    /** @param list<array{string, string}> $spans */
    private function keep(Calendar $calendar, array $spans): void
    {
        DB::transaction(function () use ($calendar, $spans): void {
            if (Calendar::query()->whereKey($calendar->id)->lockForUpdate()->doesntExist()) {
                return;
            }

            Block::query()->where('calendar_id', $calendar->id)->delete();

            foreach (array_chunk($spans, 500) as $some) {
                Block::query()->insert(array_map(fn (array $one): array => ['stay_id' => $calendar->stay_id, 'calendar_id' => $calendar->id, 'starts' => $one[0], 'ends' => $one[1], 'created_at' => now()], $some));
            }

            $calendar->update(['read_at' => now(), 'failed_at' => null, 'problem' => null, 'told_at' => null]);
        });
    }

    /** Once, when it did not answer for half a day. A short pause of the other site is no news. */
    private function tell(Calendar $calendar, Notifier $notifier): void
    {
        if ($calendar->told_at !== null || $calendar->failed_at === null || $calendar->failed_at->isAfter(now()->subHours(12))) {
            return;
        }

        $calendar->update(['told_at' => now()]);
        $link = "/host/calendar?stay={$calendar->stay_id}";
        $title = "The {$calendar->name} calendar does not answer";
        $notifier->tell($calendar->stay->user, new Alert(AlertKind::Stay, "stay-calendar.{$calendar->id}.{$calendar->failed_at->timestamp}", $title, $calendar->stay->name(), $link, new Letter($title, $title, $calendar->stay->user->firstName(), ["We cannot read the {$calendar->name} calendar of {$calendar->stay->name()} since yesterday.", 'New bookings from there do not close the nights here, so somebody could ask for the same days.', (string) $calendar->problem], button: 'Open my calendar', link: url($link), key: 'stays.news')));
    }
}
