<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\Inbox\Contracts\HelpDesk;
use App\Modules\Inspections\Contracts\Viewing;
use App\Modules\Leads\Contracts\CallLeads;
use App\Modules\Meet\Contracts\VideoRooms;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\PublicPeople;
use App\Platform\Support\FreeTimes;
use App\Platform\Support\HomeTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Books, cancels and tells about calls. The details of a person go to the one who calls, and to nobody else. */
final readonly class Booker
{
    public const MINUTES = 30;

    private const AHEAD = 7;

    /** The clock of the office of SRE. */
    private const OFFICE = [1 => ['09:00', '17:00'], 2 => ['09:00', '17:00'], 3 => ['09:00', '17:00'], 4 => ['09:00', '17:00'], 5 => ['09:00', '17:00']];

    public function __construct(private CallLeads $leads, private Viewing $viewing, private HelpDesk $desk, private Messenger $messenger, private Notifier $notifier, private PublicPeople $people, private VideoRooms $rooms) {}

    /** @return array{to: string, agreement: string, agent: int|null, agency: int|null, about: string}|null */
    public function to(string $kind, int $id): ?array
    {
        return $kind === 'sre' ? ['to' => 'Social Real Estate', 'agreement' => 'Send my details to Social Real Estate, so they can call me.', 'agent' => null, 'agency' => null, 'about' => ''] : $this->leads->to($kind, $id);
    }

    /** @return array{slots: list<string>, zone: string, minutes: int, times: list<never>} */
    public function times(?int $agent): array
    {
        $soonest = CarbonImmutable::now()->addHour();

        if ($agent === null) {
            $zone = HomeTime::zone('VIC');
            $free = FreeTimes::of(self::OFFICE, self::MINUTES, $soonest, self::AHEAD, $zone, []);
        } else {
            $hours = $this->hours($agent);
            $zone = HomeTime::zone($hours->state);
            $calls = Call::query()->where(['agent_id' => $agent, 'status' => 'booked'])->where('ends_at', '>', now())->get()->map(fn (Call $one): array => [$one->starts_at, $one->ends_at])->all();
            $free = $hours->is_on ? FreeTimes::of($hours->days, self::MINUTES, $soonest, self::AHEAD, $zone, [...array_values($calls), ...$this->viewing->busy($agent)]) : [];
        }

        return ['slots' => array_map(fn (CarbonImmutable $one): string => $one->toIso8601String(), $free), 'zone' => $zone, 'minutes' => self::MINUTES, 'times' => []];
    }

    /** Until they choose, the state comes from the address of their agency. */
    public function hours(int $agent): CallHours
    {
        $hours = CallHours::of($agent);

        if (! $hours->exists) {
            $agency = $this->people->agents([$agent])[$agent]['agencyId'] ?? null;
            $address = $agency === null ? '' : (string) ($this->people->agencies([$agency])[$agency]['address'] ?? '');
            $hours->state = preg_match('/\b('.implode('|', CallHours::STATES).')\b/', $address, $found) === 1 ? $found[1] : 'VIC';
        }

        return $hours;
    }

    /**
     * @param  array{to: string, agreement: string, agent: int|null, agency: int|null, about: string}  $to
     * @param  array{name: string, email: string|null, phone: string, words: string|null}  $person
     * @param  string  $wish  one of Wish::ABOUT
     * @return Call|null null when one of the two blocked the other
     */
    public function book(string $kind, int $id, array $to, array $person, string $wish, CarbonImmutable $at, ?User $user, Where $where, ?string $chat, bool $byVideo = false): ?Call
    {
        $times = $this->times($to['agent']);
        in_array($at->toIso8601String(), array_map(fn (string $one): string => CarbonImmutable::parse($one)->utc()->toIso8601String(), $times['slots']), true) || throw ValidationException::withMessages(['at' => 'This time is gone. Please choose another one.']);
        $about = $kind === 'home' ? $to['about'] : Wish::ABOUT[$wish];

        try {
            $call = DB::transaction(fn (): Call => Call::query()->create([
                'token' => Str::random(40), 'kind' => $kind, 'agent_id' => $to['agent'], 'agency_id' => $to['agency'], 'home_id' => $kind === 'home' ? $id : $where->home, 'person_id' => $user?->id, 'caller' => mb_substr($to['to'], 0, 160), 'about' => mb_substr($about, 0, 200),
                'name' => $person['name'], 'email' => $person['email'], 'phone' => $person['phone'], 'agreed' => $to['agreement'], 'chat' => $chat, 'source' => $where->source, 'link_id' => $where->link, 'link_user_id' => $where->linkUser,
                'starts_at' => $at, 'ends_at' => $at->addMinutes(self::MINUTES), 'zone' => $times['zone'], 'by_video' => $byVideo,
            ]));
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['at' => 'Someone just took this time. Please choose another one.']);
        }

        // The room is the same link for both, in the email and in the lead.
        $room = $byVideo ? $this->rooms->open("call.{$call->id}", $to['agent'], $kind === 'home' ? "Call about {$about}" : "Call: {$about}", Str::before($person['name'], ' '), $call->starts_at, $call->ends_at, $call->zone) : null;
        $words = "Call booked: {$call->when()}.".($room === null ? '' : "\nBy video: {$room}").($person['words'] === null ? '' : "\n\n{$person['words']}");

        if ($kind === 'sre') {
            $call->update(['ticket_id' => $this->desk->open($user, $person['name'], $person['email'], $wish === 'join' ? 'start' : 'other', "Call {$person['name']}: {$about}", "{$words}\n\nPhone: {$person['phone']}")]);
        } else {
            $lead = $this->leads->take($kind, $id, ['name' => $person['name'], 'email' => $person['email'], 'phone' => $person['phone']], $user, $about, $words, $at);

            if ($lead === null) {
                $this->rooms->close("call.{$call->id}");
                $call->delete();

                return null;
            }

            $call->update(['lead_id' => $lead]);
        }

        $this->write($call, "Your call with {$call->caller}", 'Your call is booked', [$call->when(), ...$this->how($call), "It is about: {$call->about}"], 'The time is in this email for your calendar too.');

        return $call;
    }

    public function cancel(Call $call, bool $byVisitor, ?string $reason): void
    {
        $call->update(['status' => 'cancelled', 'reason' => $reason, 'sequence' => $call->sequence + 1]);
        $call->by_video && $this->rooms->close("call.{$call->id}");
        $call->lead_id === null || $this->leads->off($call->lead_id, $byVisitor ? 'They cancelled the call.' : 'You cancelled the call.'.($reason === null ? '' : " {$reason}"));

        if (! $byVisitor) {
            $this->write($call, "Cancelled: your call with {$call->caller}", 'Your call is cancelled', array_values(array_filter([$call->when(), $reason])), 'Your calendar changes with this email.');

            return;
        }

        $call->ticket_id === null || $this->desk->add($call->ticket_id, "{$call->name} cancelled the call of {$call->when()}.");
        $agent = $call->agent_id === null ? null : User::query()->whereKey($call->agent_id)->first();
        $agent === null || $this->notifier->tell($agent, new Alert(AlertKind::Lead, "call.{$call->id}.cancelled", "{$call->name} cancelled the call", $call->when(), $call->lead_id === null ? '/my-assistant' : "/leads/{$call->lead_id}"));
    }

    public function remind(Call $call): void
    {
        $this->write($call, "Soon: your call with {$call->caller}", 'Your call is soon', [$call->when(), ...$this->how($call), 'You do not have time? Please say so with one press.'], null, false);
    }

    /** @return list<string> how the two meet */
    private function how(Call $call): array
    {
        $room = $call->by_video ? $this->rooms->link("call.{$call->id}") : null;

        return $room === null ? ["{$call->caller} calls you on {$call->phone}."] : ["By video with {$call->caller}. Open this link at the time, on a phone or a computer: {$room}", "If the video does not work, {$call->caller} can call you on {$call->phone}."];
    }

    /** @param list<string> $lines */
    private function write(Call $call, string $subject, string $title, array $lines, ?string $note, bool $entry = true): void
    {
        if ($call->email !== null && $this->messenger->canEmail()) {
            $isOff = $call->status === 'cancelled';
            $this->messenger->email($call->email, new Letter($subject, $title, Str::before($call->name, ' '), $lines, button: $isOff ? 'Find an agent' : 'See or cancel', link: $isOff ? url('/agents') : $call->link(), note: $note, calendar: $entry ? $call->invite() : null, key: 'calls.booked'));
        }
    }
}
