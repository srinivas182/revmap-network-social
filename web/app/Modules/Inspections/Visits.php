<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Leads\Contracts\VisitLeads;
use App\Modules\Listings\Contracts\OpenTime;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\VisitHome;
use App\Modules\Meet\Contracts\VideoRooms;
use App\Modules\Sharing\Contracts\ShareTrail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Books, moves and ends visits, and keeps them the same as the open times of the home. */
final class Visits
{
    public function __construct(private readonly OpenTimes $times, private readonly VisitLeads $leads, private readonly Post $post, private readonly ShareTrail $trail, private readonly VideoRooms $rooms) {}

    /** The exact words beside the box. They are kept with each booking. */
    public static function agreement(VisitHome $home): string
    {
        return "Give my details to {$home->host}, so they can run this visit and ask me about the home after it. Social Real Estate gives them to nobody else.";
    }

    /** @param array{name: string, email: string|null, phone: string|null, people?: int|null} $person */
    public function book(OpenTime $time, array $person, ?User $user): Booking
    {
        $booking = DB::transaction(function () use ($time, $person, $user): Booking {
            $this->lock("visit.{$time->id}");
            $home = $time->home;
            // Pressed twice, or booked again: still one booking.
            $booking = $this->sameAt($time->id, $person)->where('status', 'booked')->first() ?? $this->make($home, $time->start, $time->end, $person, $user, ['visit_id' => $time->id]);
            $booking->fill(['people' => $person['people'] ?? 1, 'agreed' => self::agreement($home)])->save();

            return $booking;
        });

        if ($booking->wasRecentlyCreated) {
            $this->tell($booking, $time->home, 'booked', Booking::when($time->start, $time->end, $time->home->zone));
            $this->trail->step($booking->listing_id, 'booked', $booking->mark(), $user);
            $this->post->booked($booking, $time->home);
        }

        return $booking;
    }

    /** @param array{name: string, email: string|null, phone: string|null, people?: int|null} $person */
    public function ask(VisitHome $home, CarbonImmutable $start, array $person, ?User $user, bool $byVideo = false): Booking
    {
        $booking = DB::transaction(function () use ($home, $start, $person, $user, $byVideo): Booking {
            $this->lock("agent.{$home->agentId}");
            $minutes = $this->mustBeFree($home, $start);

            return $this->make($home, $start, $start->addMinutes($minutes), $person, $user, ['is_private' => true, 'by_video' => $byVideo, 'status' => 'asked', 'agreed' => self::agreement($home), 'people' => $person['people'] ?? 1]);
        });
        $this->tell($booking, $home, 'booked', ($byVideo ? 'Asks for a video visit: ' : 'Asks for ').Booking::when($booking->starts_at, $booking->ends_at, $home->zone), true);
        $this->trail->step($booking->listing_id, 'booked', $booking->mark(), $user);
        $this->post->asked($booking, $home);

        return $booking;
    }

    /**
     * The agent and the visitor agreed on this time already, so nobody has to say yes again. A second day moves the visit.
     *
     * @param  array{name: string, email: string|null, phone: string|null, person: int|null, agreed: string}  $who
     */
    public function agree(VisitHome $home, CarbonImmutable $start, array $who, int $leadId): Booking
    {
        $booking = Booking::query()->where(['lead_id' => $leadId, 'listing_id' => $home->id, 'is_private' => true])->whereNull('came_at')->coming()->first();

        if ($booking !== null) {
            $this->confirm($booking, $home, $start);
        } else {
            $user = $who['person'] === null ? null : User::query()->find($who['person']);
            $booking = $this->make($home, $start, $start->addMinutes($this->minutes($home)), $who, $user, ['is_private' => true, 'status' => 'booked', 'agreed' => $who['agreed'], 'people' => 1, 'lead_id' => $leadId]);
            $this->post->booked($booking, $home);
        }

        $this->tell($booking, $home, 'booked', Booking::when($booking->starts_at, $booking->ends_at, $home->zone));

        return $booking;
    }

    /** @return list<CarbonImmutable> when the agent of this home can show it to one person */
    public function slots(VisitHome $home, ?int $except = null): array
    {
        if ($home->agentId === null || ! $home->isOpen) {
            return [];
        }

        $hours = Hours::of($home->agentId);

        return $hours->is_on ? $hours->free($home->zone, $this->busy($home->agentId, $except)) : [];
    }

    public function minutes(VisitHome $home): int
    {
        return $home->agentId === null ? 30 : Hours::of($home->agentId)->minutes;
    }

    /** Another time, chosen by the visitor. An open home is sure at once; a private visit asks the agent again. */
    public function change(Booking $booking, VisitHome $home, OpenTime|CarbonImmutable $to): void
    {
        DB::transaction(function () use ($booking, $home, $to): void {
            if ($to instanceof OpenTime) {
                $booking->fill(['visit_id' => $to->id, 'is_private' => false, 'by_video' => false, 'starts_at' => $to->start, 'ends_at' => $to->end, 'status' => 'booked']);
            } else {
                $this->lock("agent.{$home->agentId}");
                $booking->fill(['visit_id' => null, 'is_private' => true, 'starts_at' => $to, 'ends_at' => $to->addMinutes($this->mustBeFree($home, $to, $booking->id)), 'status' => 'asked']);
            }

            $booking->fill(['sequence' => $booking->sequence + 1, 'reminded_at' => null, 'texted_at' => null])->save();
        });
        // A room opens again when the agent says yes to the new time.
        $this->rooms->close("visit.{$booking->id}");
        $booking->status === 'booked' ? $this->post->moved($booking, $home) : $this->post->asked($booking, $home);
    }

    /** The agent says yes, or names another time for a private visit. */
    public function confirm(Booking $booking, VisitHome $home, ?CarbonImmutable $start = null): void
    {
        $moves = $start !== null && ! $start->equalTo($booking->starts_at);
        $long = (int) $booking->starts_at->diffInMinutes($booking->ends_at);
        $booking->update(['status' => 'booked', 'sequence' => $booking->sequence + ($moves ? 1 : 0), ...($moves ? ['starts_at' => $start, 'ends_at' => $start->addMinutes($long), 'reminded_at' => null, 'texted_at' => null] : [])]);
        $booking->by_video && $this->rooms->open("visit.{$booking->id}", $home->agentId, "Visit by video: {$home->address}", Str::before($booking->name, ' '), $booking->starts_at, $booking->ends_at, $home->zone);
        $moves ? $this->post->moved($booking, $home) : $this->post->booked($booking, $home);
    }

    public function cancel(Booking $booking, VisitHome $home, bool $byVisitor, ?string $reason = null): void
    {
        if ($booking->status === 'cancelled') {
            return;
        }

        $booking->update(['status' => 'cancelled', 'sequence' => $booking->sequence + 1, 'reason' => $reason]);
        $this->rooms->close("visit.{$booking->id}");
        $byVisitor && $this->tell($booking, $home, 'cancelled', $reason);
        $this->post->cancelled($booking, $home, $byVisitor);
    }

    /**
     * Someone stands at the door.
     *
     * @param  array{name: string, email: string|null, phone: string|null, people?: int|null}  $person
     * @param  string|null  $key  the same visitor sent twice has the same key
     */
    public function arrive(OpenTime $time, array $person, ?User $user, string $by, bool $agreed, ?string $key = null, ?CarbonImmutable $at = null): Booking
    {
        [$booking, $isNew] = DB::transaction(function () use ($time, $person, $user, $by, $agreed, $key, $at): array {
            $this->lock("visit.{$time->id}");
            $booking = ($key === null ? null : Booking::query()->where('key', $key)->first()) ?? $this->sameAt($time->id, $person)->first() ?? $this->make($time->home, $time->start, $time->end, $person, $user, ['visit_id' => $time->id]);
            $isNew = $booking->came_at === null;
            $booking->fill(['key' => $booking->key ?? $key, 'status' => 'booked', 'came_at' => $booking->came_at ?? $at ?? now(), 'came_by' => $booking->came_by ?? $by, 'people' => max($booking->people, $person['people'] ?? 1), 'email' => $booking->email ?? $person['email'], 'phone' => $booking->phone ?? $person['phone'], 'agreed' => $booking->agreed ?? ($agreed ? self::agreement($time->home) : null)])->save();

            return [$booking, $isNew];
        });
        $isNew && $this->tell($booking, $time->home, 'visited', null);
        $isNew && $this->post->arrived($booking, $time->home, $user !== null);
        // Added by the agent: the browser on this page is the agent's, so only what is known already counts.
        $by === 'qr' ? $this->trail->step($booking->listing_id, 'came', $booking->mark(), $user) : $this->trail->follow($booking->listing_id, 'came', $booking->mark());

        return $booking;
    }

    /** The times or the home changed, here or in the CRM. Everyone who booked hears of it once. */
    public function follow(int $homeId): void
    {
        $home = $this->times->home($homeId);

        foreach (Booking::query()->where('listing_id', $homeId)->coming()->whereNull('came_at')->get() as $booking) {
            if ($home === null) {
                continue;
            }

            $booking->update(['agent_id' => $home->agentId, 'agency_id' => $home->agencyId]);
            $time = $booking->visit_id === null ? null : $this->times->find($booking->visit_id);

            if (! $home->isOpen) {
                $this->cancel($booking, $home, false, 'This home is not open to visit any more.');
            } elseif (! $booking->is_private && $time === null) {
                $this->cancel($booking, $home, false, 'This open home is not on any more.');
            } elseif ($time !== null && ! ($time->start->equalTo($booking->starts_at) && $time->end->equalTo($booking->ends_at))) {
                $booking->update(['starts_at' => $time->start, 'ends_at' => $time->end, 'sequence' => $booking->sequence + 1, 'reminded_at' => null, 'texted_at' => null]);
                $this->post->moved($booking, $home);
            }
        }
    }

    /** @param list<string> $wants */
    public function tell(Booking $booking, VisitHome $home, string $kind, ?string $words, bool $needsAnswer = false, array $wants = ['visit'], ?int $by = null): void
    {
        // Without a yes, their details stay on the visitor list and go nowhere else.
        if ($booking->agreed !== null) {
            $lead = $this->leads->note($home->id, $booking->person(), $booking->person_id, $kind, $words, $booking->agreed, $wants, $needsAnswer, $by);
            $lead === null || $booking->update(['lead_id' => $lead]);
        }
    }

    private function mustBeFree(VisitHome $home, CarbonImmutable $start, ?int $except = null): int
    {
        return array_filter($this->slots($home, $except), fn (CarbonImmutable $one): bool => $one->equalTo($start)) === [] ? throw ValidationException::withMessages(['at' => 'This time was just taken. Please choose another.']) : $this->minutes($home);
    }

    /** @return list<array{CarbonImmutable, CarbonImmutable}> */
    public function busy(int $agentId, ?int $except = null): array
    {
        $mine = Booking::query()->where('agent_id', $agentId)->where('is_private', true)->when($except !== null, fn (Builder $query) => $query->whereKeyNot($except))->coming()->get();

        return [...array_map(fn (Booking $one): array => [$one->starts_at, $one->ends_at], array_values($mine->all())), ...$this->times->busy($agentId)];
    }

    /**
     * @param  array{name: string, email: string|null, phone: string|null, people?: int|null}  $person
     * @param  array<string, mixed>  $more
     */
    private function make(VisitHome $home, CarbonImmutable $start, CarbonImmutable $end, array $person, ?User $user, array $more): Booking
    {
        return Booking::query()->create(['token' => Str::random(40), 'listing_id' => $home->id, 'agency_id' => $home->agencyId, 'agent_id' => $home->agentId, 'person_id' => $user?->id, 'name' => $person['name'], 'email' => $person['email'], 'phone' => $person['phone'], 'starts_at' => $start, 'ends_at' => $end, 'status' => 'booked', ...$more]);
    }

    /**
     * @param  array{name: string, email: string|null, phone: string|null, people?: int|null}  $person
     * @return Builder<Booking>
     */
    private function sameAt(int $visit, array $person): Builder
    {
        return Booking::query()->where('visit_id', $visit)->where(fn (Builder $any) => $any->when($person['email'] !== null, fn (Builder $query) => $query->orWhere('email', $person['email']))->when($person['phone'] !== null, fn (Builder $query) => $query->orWhereRaw("regexp_replace(phone, '[^0-9]', '', 'g') = ?", [preg_replace('/\D/', '', (string) $person['phone'])]))->when($person['email'] === null && $person['phone'] === null, fn (Builder $query) => $query->whereRaw('false')))->latest('id');
    }

    private function lock(string $what): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["inspections.{$what}"]);
    }
}
