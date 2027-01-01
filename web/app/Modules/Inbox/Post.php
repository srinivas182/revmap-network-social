<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Live;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Events\EventRecorder;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The only way a message is written. It is kept first; then the others hear of it. */
final class Post
{
    /** An email follows only for someone who did not look for this long. */
    private const WAIT = 10;

    public function __construct(private readonly EventRecorder $events, private readonly Notifier $notifier, private readonly Live $live, private readonly Settings $settings, private readonly PrivateFiles $files) {}

    /**
     * @param  list<array{bytes: string, name: string, mime: string}>  $files
     * @param  bool  $isAuto  a workflow wrote it, in the name of this person
     * @param  bool  $isTold  they hear of it in another way, so no second alert follows
     */
    public function write(Thread $thread, Side $side, ?User $by, ?string $words, string $key, array $files = [], bool $byEmail = false, bool $isTold = false, bool $isAuto = false): Message
    {
        $words = $words === null || trim($words) === '' ? null : trim($words);

        if ($thread->topic === Thread::STAY && in_array($side, [Side::Asker, Side::Agent], true)) {
            abort_if($thread->hasEnded(), 422, 'This chat is closed. You can still read it.');
            abort_if(self::hasBankNumbers($words), 422, 'Do not send bank or card numbers here. Pay only on the page of the owner, so your money is protected.');
        }

        [$message, $isNew] = DB::transaction(function () use ($thread, $side, $by, $words, $key, $files, $byEmail, $isAuto): array {
            $thread->setRawAttributes(Thread::query()->whereKey($thread->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            $old = $thread->messages()->where('key', $key)->first();

            if ($old !== null) {
                return [$old, false];
            }

            $message = Message::query()->create(['thread_id' => $thread->id, 'user_id' => $by?->id, 'side' => $side, 'words' => $words, 'home_id' => self::homeIn($words), 'key' => $key, 'by_email' => $byEmail, 'is_auto' => $isAuto]);
            $this->files->keep($message, $files);

            if ($side === Side::Note) {
                return [$message, true];
            }

            $thread->fill(['last_id' => $message->id, 'last_at' => $message->created_at, 'last_side' => $side->value, 'last_words' => Str::limit($words === null ? ($files === [] ? '' : 'Sent a file') : (string) preg_replace('/\s+/', ' ', $words), 150)]);
            $side === Side::Asker && $this->waits($thread);

            // An automatic answer is polite, but the person still waits for a real one. So it never counts as the first answer.
            if ($isAuto) {
                $thread->guest_email === null || $thread->fill(['guest_due_at' => $thread->guest_due_at ?? now()->addMinute()]);
            } elseif ($side === Side::Agent || $side === Side::Support) {
                $thread->fill(['first_answer' => $thread->first_answer ?? ($thread->waits_since === null ? null : (int) $thread->waits_since->diffInSeconds(now(), true)), 'waits_since' => null, 'due_at' => null]);
                // A few messages in a row are one email.
                $thread->guest_email === null || $thread->fill(['guest_due_at' => $thread->guest_due_at ?? now()->addMinute()]);
                $thread->isSupport() || $this->events->record(new Answered($thread->id, $thread->lead_id, (int) $by?->id));
            }

            $thread->save();
            $by === null || $isAuto || DB::table('thread_people')->where(['thread_id' => $thread->id, 'user_id' => $by->id])->update(['read_to' => $message->id]);

            return [$message, true];
        });

        $isNew && $side !== Side::Note && $this->tell($thread, $message, $by, $isTold);

        return $message;
    }

    /** A BSB with an account number, or a card number. A phone number or a date is none of these. */
    private static function hasBankNumbers(?string $words): bool
    {
        $words = (string) $words;

        if (preg_match('/\b(?:bsb|account\s*(?:no|number|#))\b\D{0,12}\d{3}/i', $words) === 1 || preg_match('/(?<!\d)\d{3}[- ]\d{3}\D{1,12}\d{6,10}(?!\d)/', $words) === 1) {
            return true;
        }

        preg_match_all('/(?<![\d+])(?:\d[ -]?){13,19}(?!\d)/', $words, $found);

        foreach ($found[0] as $one) {
            $sum = 0;

            foreach (array_reverse(str_split((string) preg_replace('/\D/', '', $one))) as $at => $digit) {
                $sum += $at % 2 === 0 ? (int) $digit : array_sum(str_split((string) ((int) $digit * 2)));
            }

            if ($sum % 10 === 0) {
                return true;
            }
        }

        return false;
    }

    /** SRE Support is ready with a question. The person who asked hears it, and can say that it did not help. */
    public function done(Thread $thread): void
    {
        $this->write($thread, Side::Event, null, 'SRE Support marked this as done. Did it help?', 'done.'.now()->timestamp, isTold: true);
        $asked = array_keys(array_filter($thread->people(), fn (array $one): bool => $one['side'] === Side::Asker->value));

        foreach (User::query()->whereKey($asked)->get() as $user) {
            $this->notifier->tell($user, new Alert(AlertKind::Support, "ticket.{$thread->id}.done.".now()->timestamp, 'Your question is marked as done', "{$thread->about}. Did it help? If not, write back and we open it again.", "/messages/{$thread->id}", isEmailed: false));
        }
    }

    /** This person has seen everything up to now. */
    public function seen(Thread $thread, User $user): void
    {
        $changed = DB::table('thread_people')->where(['thread_id' => $thread->id, 'user_id' => $user->id])->where('read_to', '<', $thread->last_id)->update(['read_to' => $thread->last_id]);
        $this->notifier->seen($user->id, "chat.{$thread->id}.");
        $thread->lead_id === null || $this->notifier->seen($user->id, "lead.{$thread->lead_id}.");

        // The other side sees that it was read.
        if ($changed > 0) {
            $this->live->nudge(array_values(array_diff(array_keys($thread->people()), [$user->id])), "thread.{$thread->id}");
        }
    }

    private function waits(Thread $thread): void
    {
        $thread->fill(['closed_at' => null, 'helped' => null, 'waits_since' => $thread->waits_since ?? now()]);

        if ($thread->isSupport() && $thread->due_at === null) {
            $isUrgent = Topic::tryFrom($thread->topic)?->isUrgent() ?? false;
            $thread->fill(['due_at' => now()->addHours((int) $this->settings->get($isUrgent ? 'support.urgent-hours' : 'support.hours'))]);
        }
    }

    private function tell(Thread $thread, Message $message, ?User $by, bool $isTold): void
    {
        $people = $thread->people();
        $others = array_diff(array_keys($people), [$by?->id]);
        $from = $message->side === Side::Support ? 'SRE Support' : ($by->name ?? $thread->name);

        // The other side hears it. Two people of one agency do not get an alert for each other's words.
        foreach ($isTold ? [] : User::query()->whereKey(array_filter($others, fn (int $id): bool => ! in_array($people[$id]['side'], [$message->side->value, Side::Owner->value], true)))->get() as $user) {
            // One alert until they look, however many messages come. The words stay on the site, where only they can read them.
            $this->notifier->tell($user, new Alert($thread->isSupport() ? AlertKind::Support : AlertKind::Chat, "chat.{$thread->id}.{$people[$user->id]['read']}", "{$from} wrote to you", $thread->about, "/messages/{$thread->id}", text: "{$from} wrote to you on Social Real Estate. ".url("/messages/{$thread->id}"), wait: self::WAIT));
        }

        if ($thread->isSupport() && $message->side === Side::Asker) {
            $staff = $thread->staff_id === null ? null : User::query()->whereKey($thread->staff_id)->first();
            $staff === null || $this->notifier->tell($staff, new Alert(AlertKind::Support, "ticket.{$thread->id}.{$message->id}", "{$thread->name} answered", $thread->about, "/admin/support/{$thread->id}", wait: self::WAIT));
            $others = [...$others, ...User::query()->where('is_staff', true)->pluck('id')->map(fn (mixed $id): int => (int) $id)->all()];
        }

        $this->live->nudge(array_values([...$others, ...($by === null ? [] : [$by->id])]), "thread.{$thread->id}");
    }

    /** A link to a home on this site shows as the home itself. */
    private static function homeIn(?string $words): ?int
    {
        return $words !== null && preg_match('~'.preg_quote((string) parse_url(url('/'), PHP_URL_HOST), '~').'(?::\d+)?/property/(?:[a-z0-9-]*-)?(\d+)\b~i', $words, $part) === 1 ? (int) $part[1] : null;
    }
}
