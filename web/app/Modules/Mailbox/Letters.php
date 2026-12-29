<?php

declare(strict_types=1);

namespace App\Modules\Mailbox;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Writes, sends, moves and cleans mail between members. Nothing leaves SRE, and nobody sees an email address. */
final readonly class Letters
{
    public const BOXES = ['inbox', 'sent', 'drafts', 'spam', 'trash'];

    public const MOST_PEOPLE = 20;

    private const MOST_A_DAY = 60;

    private const TRASH_DAYS = 30;

    public function __construct(private Conversations $talks, private Notifier $notifier, private MailFiles $files) {}

    /** The line of this person for one mail. */
    public function line(User $user, int $mailId): Builder
    {
        return DB::table('mail_boxes')->where(['user_id' => $user->id, 'mail_id' => $mailId]);
    }

    /**
     * @param  array{to: list<int>, cc: list<int>, bcc: list<int>}  $people
     * @param  list<UploadedFile>  $files
     * @param  list<int>  $keep  files of the draft that stay
     */
    public function draft(User $user, ?Mail $mail, ?Mail $answers, array $people, string $subject, string $body, array $files, array $keep): Mail
    {
        return DB::transaction(function () use ($user, $mail, $answers, $people, $subject, $body, $files, $keep): Mail {
            $mail ??= new Mail(['from_id' => $user->id, 'thread_id' => $answers?->root()]);
            $mail->fill(['subject' => $subject === '' ? 'No subject' : $subject, 'body' => $body, 'drafted' => $people])->save();
            DB::table('mail_boxes')->insertOrIgnore(['mail_id' => $mail->id, 'user_id' => $user->id, 'part' => 'from', 'box' => 'drafts', 'read_at' => now()]);
            $this->files->drop($mail->files()->whereKeyNot($keep)->get());

            if ($mail->files()->count() + count($files) > MailFiles::MOST) {
                throw ValidationException::withMessages(['files' => 'At most '.MailFiles::MOST.' files in one mail.']);
            }

            $this->files->add($mail, $files);

            return $mail;
        });
    }

    public function send(User $user, Mail $mail): void
    {
        DB::transaction(function () use ($user, $mail): void {
            $parts = $mail->drafted ?? ['to' => [], 'cc' => [], 'bcc' => []];
            // Someone who stands in two boxes gets it once, in the first of them.
            $all = [];

            foreach (['to', 'cc', 'bcc'] as $part) {
                foreach ($parts[$part] as $id) {
                    $all[$id] ??= $part;
                }
            }

            unset($all[$user->id]);
            $people = User::query()->whereKey(array_keys($all))->where('is_staff', false)->get();
            $this->check($user, $mail, $people);
            $mail->update(['sent_at' => now(), 'drafted' => null]);
            $this->line($user, $mail->id)->update(['box' => 'sent']);
            // Whoever put this sender in Spam before gets the next ones there too, and hears nothing.
            $away = array_map(intval(...), DB::table('mail_unwanted')->where('from_id', $user->id)->whereIn('user_id', $people->modelKeys())->pluck('user_id')->all());
            // An answer to something in Trash or Spam comes back with it only for the person who answers.
            DB::table('mail_boxes')->insert($people->map(fn (User $one): array => ['mail_id' => $mail->id, 'user_id' => $one->id, 'part' => $all[$one->id], 'box' => in_array($one->id, $away, true) ? 'spam' : 'inbox'])->all());

            foreach ($people->except($away) as $one) {
                $this->notifier->tell($one, new Alert(AlertKind::Chat, "mail.{$mail->id}", "{$user->firstName()} sent you an SRE Mail", $mail->subject, "/mail/{$mail->id}", wait: 5));
            }
        });
    }

    /** @param Collection<int, User> $people */
    private function check(User $user, Mail $mail, Collection $people): void
    {
        $fail = fn (string $words) => throw ValidationException::withMessages(['to' => $words]);

        if ($people->isEmpty()) {
            $fail('Choose who gets it.');
        }

        if ($people->count() > self::MOST_PEOPLE) {
            $fail('At most '.self::MOST_PEOPLE.' people in one mail.');
        }

        if (! $this->talks->mayWrite($user->id)) {
            $fail('You cannot write to others now. Ask SRE Support why.');
        }

        if (Mail::query()->where('from_id', $user->id)->where('sent_at', '>', now()->subDay())->count() >= self::MOST_A_DAY) {
            $fail('You sent '.self::MOST_A_DAY.' mails today. You can send more tomorrow.');
        }

        // Whoever wrote to me can always get an answer. For everyone else the rules of chat count.
        $known = DB::table('mail_boxes')->join('mails', 'mails.id', '=', 'mail_id')->where('mail_boxes.user_id', $user->id)->whereNotNull('sent_at')->whereIn('from_id', $people->modelKeys())->pluck('from_id')->all();

        foreach ($people as $one) {
            $why = in_array($one->id, $known, false) ? ($this->talks->areApart($user->id, $one->id) || $one->suspended_at !== null ? 'You cannot write to this person now.' : null) : $this->talks->whyNot($user, $one);
            $why === null || $fail("{$one->firstName()}: {$why}");
        }
    }

    /** @param list<int> $mailIds */
    public function move(User $user, array $mailIds, string $to): int
    {
        $lines = DB::table('mail_boxes')->where('user_id', $user->id)->whereIn('mail_id', $mailIds);
        $this->remember($user, $mailIds, $to);

        return match ($to) {
            // Back to where it was.
            'back' => (clone $lines)->whereIn('box', ['spam', 'trash'])->update(['box' => DB::raw("coalesce(was, 'inbox')"), 'was' => null, 'moved_at' => null]),
            'inbox' => (clone $lines)->where('part', '<>', 'from')->update(['box' => 'inbox', 'was' => null, 'moved_at' => null]),
            'spam' => (clone $lines)->where('part', '<>', 'from')->where('box', '<>', 'spam')->update(['was' => DB::raw("case when box = 'trash' then coalesce(was, 'inbox') else box end"), 'box' => 'spam', 'moved_at' => now()]),
            // From Trash it is gone, for this person only.
            'gone' => (clone $lines)->where('box', 'trash')->delete(),
            default => (clone $lines)->where('box', '<>', 'trash')->update(['was' => DB::raw("case when box = 'spam' then coalesce(was, 'inbox') else box end"), 'box' => 'trash', 'moved_at' => now()]),
        };
    }

    /**
     * Spam is about the sender: the next mails go there too. Taking a mail out of Spam ends that.
     *
     * @param  list<int>  $mailIds
     */
    private function remember(User $user, array $mailIds, string $to): void
    {
        $from = fn (?string $box): array => DB::table('mail_boxes')->join('mails', 'mails.id', '=', 'mail_id')->where('mail_boxes.user_id', $user->id)->whereIn('mail_id', $mailIds)->where('part', '<>', 'from')->whereNotNull('from_id')->when($box !== null, fn (Builder $query) => $query->where('box', $box))->distinct()->pluck('from_id')->all();

        if ($to === 'spam') {
            DB::table('mail_unwanted')->insertOrIgnore(array_map(fn (mixed $id): array => ['user_id' => $user->id, 'from_id' => $id, 'created_at' => now()], $from(null)));
        } elseif (in_array($to, ['inbox', 'back'], true)) {
            DB::table('mail_unwanted')->where('user_id', $user->id)->whereIn('from_id', $from('spam'))->delete();
        }
    }

    public function unread(int $userId): int
    {
        return DB::table('mail_boxes')->where(['user_id' => $userId, 'box' => 'inbox'])->whereNull('read_at')->count();
    }

    /** Every night: old Trash goes, and a mail that nobody has any more. */
    public function clean(): int
    {
        DB::table('mail_boxes')->where('box', 'trash')->where('moved_at', '<', now()->subDays(self::TRASH_DAYS))->delete();
        $count = 0;

        // One that a person reported stays until SRE has decided.
        foreach (Mail::query()->with('files')->whereNotExists(fn (Builder $line) => $line->from('mail_boxes')->whereColumn('mail_id', 'mails.id'))->whereNotExists(fn (Builder $line) => $line->from('mail_reports')->whereColumn('mail_id', 'mails.id')->whereNull('decided_at'))->limit(2000)->get() as $mail) {
            $this->files->drop($mail->files);
            $mail->delete();
            $count++;
        }

        return $count;
    }
}
