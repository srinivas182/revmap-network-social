<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Modules\Meet\Contracts\VideoRooms;
use App\Platform\Support\CalendarFile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A call that a visitor booked with Ask SRE.
 *
 * @property int $id
 * @property string $token
 * @property string $kind
 * @property int|null $agent_id
 * @property int|null $agency_id
 * @property int|null $home_id
 * @property int|null $lead_id
 * @property int|null $ticket_id
 * @property int|null $person_id
 * @property string $caller
 * @property string $about
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string $agreed
 * @property string|null $chat
 * @property string $source
 * @property int|null $link_id
 * @property int|null $link_user_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string $zone
 * @property string $status
 * @property bool $by_video
 * @property string|null $reason
 * @property int $sequence
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable|null $cleared_at
 * @property CarbonImmutable $created_at
 */
final class Call extends Model
{
    /** What stays of someone who left is a number. */
    public const CLEARED = ['name' => 'Removed', 'email' => null, 'phone' => null, 'person_id' => null, 'reason' => null];

    protected $table = 'assistant_calls';

    protected $guarded = [];

    protected $attributes = ['status' => 'booked', 'sequence' => 0, 'by_video' => false];

    protected function casts(): array
    {
        return ['by_video' => 'boolean', ...array_fill_keys(['starts_at', 'ends_at', 'reminded_at', 'cleared_at', 'created_at'], 'immutable_datetime')];
    }

    /** Our link to the video room, while the call is on. */
    public function room(): ?string
    {
        return $this->by_video ? app(VideoRooms::class)->link("call.{$this->id}") : null;
    }

    public function link(): string
    {
        return url("/call/{$this->token}");
    }

    public function when(): string
    {
        return $this->starts_at->setTimezone($this->zone)->format('l j F, g:i a').' ('.Str::afterLast($this->zone, '/').' time)';
    }

    /** @return array{text: string, method: string} */
    public function invite(): array
    {
        $isOff = $this->status === 'cancelled';
        $host = 'mailto:'.config('mail.from.address');
        $room = $this->room();

        return ['method' => $isOff ? 'CANCEL' : 'REQUEST', 'text' => CalendarFile::file($isOff ? 'CANCEL' : 'REQUEST', [CalendarFile::event("call-{$this->id}", $this->starts_at, $this->ends_at, "Call with {$this->caller}", $room ?? 'By phone', ($room === null ? "{$this->caller} calls you." : "Open {$room} at the time.")." Cancel: {$this->link()}", $this->sequence, $isOff ? 'CANCELLED' : 'CONFIRMED', [
            "ORGANIZER;CN=Social Real Estate:{$host}", "ATTENDEE;PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:{$this->email}",
        ])])];
    }
}
