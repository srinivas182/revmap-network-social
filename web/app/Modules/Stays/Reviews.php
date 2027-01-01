<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Audit\Audit;
use Illuminate\Support\Facades\DB;

/** Reviews of stays that really took place. Nobody can pay for one, and nobody can write one without a confirmed stay. */
final readonly class Reviews
{
    public function __construct(private Notifier $notifier, private Audit $audit) {}

    /** From the day of leaving, for two weeks. */
    public function isOpen(StayTrip $trip): bool
    {
        $today = Nights::today();

        return $trip->status === 'confirmed' && $today->greaterThanOrEqualTo($trip->leave) && $today->lessThanOrEqualTo($trip->leave->addDays(Review::DAYS));
    }

    /** @param 'guest'|'owner' $side */
    public function write(StayTrip $trip, string $side, int $stars, ?string $words): void
    {
        abort_unless($this->isOpen($trip), 409, 'The time to write is over.');

        DB::transaction(function () use ($trip, $side, $stars, $words): void {
            StayTrip::query()->whereKey($trip->id)->lockForUpdate()->value('id');
            abort_if(Review::query()->where(['stay_trip_id' => $trip->id, 'side' => $side])->exists(), 409, 'You wrote one already.');
            Review::query()->create(['stay_trip_id' => $trip->id, 'stay_id' => $trip->stay_id, 'side' => $side, 'stars' => $stars, 'words' => blank($words) ? null : trim((string) $words)]);
            Review::query()->where('stay_trip_id', $trip->id)->count() === 2 && $this->show($trip);
        });
    }

    /** Each hour: asks both after a stay, and shows what one of them wrote when the time is over. */
    public function look(): int
    {
        $today = Nights::today();
        $over = StayTrip::query()->with(['stay.user', 'guest'])->where('status', 'confirmed')->whereNull('asked_review_at')->whereBetween('leave', [$today->subDays(5)->toDateString(), $today->subDay()->toDateString()])->limit(500)->get();

        foreach ($over as $one) {
            $one->update(['asked_review_at' => now()]);
            $this->tell($one->guest, "stay-review.{$one->id}.guest", "How was {$one->stay->name()}?", ['Two questions, one minute. It helps the next guest.', "{$one->stay->user->firstName()} reads it only after both of you wrote, or after ".Review::DAYS.' days.'], "/trips/{$one->id}", 'Write a review');
            $this->tell($one->stay->user, "stay-review.{$one->id}.owner", "How was {$one->guest->firstName()} as a guest?", ['Other owners see it when this guest books with them.', 'Your guest reads it only after both of you wrote, or after '.Review::DAYS.' days.'], '/host/guests', 'Write a review');
        }

        $late = StayTrip::query()->with(['stay.user', 'guest'])->whereIn('id', Review::query()->select('stay_trip_id')->whereNull('shown_at'))->where('leave', '<', $today->subDays(Review::DAYS)->toDateString())->limit(500)->get();
        $late->each($this->show(...));

        return $over->count() + $late->count();
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{average: float, count: int}>
     */
    public function stars(array $ids): array
    {
        return Review::open()->whereIn('stay_id', $ids)->toBase()->selectRaw('stay_id, round(avg(stars), 1) as average, count(*) as total')->groupBy('stay_id')->get()->mapWithKeys(fn (object $one): array => [(int) $one->stay_id => ['average' => (float) $one->average, 'count' => (int) $one->total]])->all();
    }

    /** @return array{average: float, count: int}|null what owners said about this guest */
    public function guest(int $userId): ?array
    {
        $found = Review::query()->where('side', 'owner')->whereNotNull('shown_at')->whereNull('hidden_at')->whereHas('trip', fn ($trip) => $trip->where('guest_id', $userId))->toBase()->selectRaw('round(avg(stars), 1) as average, count(*) as total')->first();

        return $found === null || (int) $found->total === 0 ? null : ['average' => (float) $found->average, 'count' => (int) $found->total];
    }

    /**
     * People this visitor introduced or was introduced by, who stayed there and said that their network may know.
     *
     * @param  list<int>  $ids
     * @return array<int, list<string>> stay => first names
     */
    public function friends(?User $visitor, array $ids): array
    {
        if ($visitor === null) {
            return [];
        }

        $trips = StayTrip::query()->with('guest')->whereIn('stay_id', $ids)->where(['status' => 'confirmed', 'shows_friends' => true])->where('leave', '<=', Nights::today()->toDateString())->where('guest_id', '<>', $visitor->id)
            ->whereHas('guest', fn ($guest) => $guest->where(fn ($any) => $any->where('introduced_by', $visitor->id)->when($visitor->introduced_by !== null, fn ($one) => $one->orWhere('id', $visitor->introduced_by)->orWhere('introduced_by', $visitor->introduced_by))))->orderByDesc('leave')->limit(200)->get();

        return $trips->groupBy('stay_id')->map(fn ($some): array => array_slice(array_values(array_unique($some->map(fn (StayTrip $one): string => $one->guest->firstName())->all())), 0, 3))->all();
    }

    /** Only for one of the four reasons, and it is written down who did it. */
    public function takeOff(User $by, Review $review, string $why): void
    {
        $review->update(['hidden_at' => now(), 'hidden_by' => $by->id, 'hidden_why' => $why]);
        $this->audit->record('stay.review-off', "stay-review:{$review->id}", reason: Review::WHY[$why]);
        $writer = $review->side === 'guest' ? $review->trip->guest : $review->trip->stay->user;
        $this->tell($writer, "stay-review-off.{$review->id}", 'We took your review off', ["It was about {$review->trip->stay->name()}.", 'Why: '.Review::WHY[$why].'. A bad review is never a reason.'], $review->side === 'guest' ? "/trips/{$review->stay_trip_id}" : '/host/guests', 'Open it');
    }

    private function show(StayTrip $trip): void
    {
        if (Review::query()->where('stay_trip_id', $trip->id)->whereNull('shown_at')->update(['shown_at' => now()]) === 0) {
            return;
        }

        $trip->loadMissing(['stay.user', 'guest']);
        $sides = Review::query()->where('stay_trip_id', $trip->id)->pluck('side')->all();
        in_array('guest', $sides, true) && $this->tell($trip->stay->user, "stay-review-shown.{$trip->id}.owner", "{$trip->guest->firstName()} wrote about {$trip->stay->name()}", ['You can read it now, and answer once.'], '/host/guests', 'Read it');
        in_array('owner', $sides, true) && $this->tell($trip->guest, "stay-review-shown.{$trip->id}.guest", "{$trip->stay->user->firstName()} wrote about you", ['You can read it now.'], "/trips/{$trip->id}", 'Read it');
    }

    /** @param list<string> $lines */
    private function tell(User $user, string $key, string $title, array $lines, string $link, string $button): void
    {
        $this->notifier->tell($user, new Alert(AlertKind::Stay, $key, $title, $lines[0], $link, new Letter($title, $title, $user->firstName(), $lines, button: $button, link: url($link), key: 'stays.trips')));
    }
}
