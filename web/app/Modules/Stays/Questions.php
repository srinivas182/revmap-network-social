<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use Illuminate\Validation\ValidationException;

/** A question about a home goes to its owner, and never to SRE. */
final readonly class Questions
{
    /** One person may wait for this many answers about one home. */
    private const MOST = 5;

    public function __construct(private Notifier $notifier, private Messenger $messenger) {}

    public function ask(Stay $stay, ?User $user, string $name, ?string $email, string $words): StayQuestion
    {
        $mine = fn () => StayQuestion::waiting()->where('stay_id', $stay->id)->when($user !== null, fn ($query) => $query->where('user_id', $user?->id), fn ($query) => $query->where('email', $email));
        $same = $mine()->where('words', $words)->first();

        // Pressed twice: the owner hears it once.
        if ($same !== null) {
            return $same;
        }

        if ($mine()->count() >= self::MOST) {
            throw ValidationException::withMessages(['words' => 'The owner has '.self::MOST.' questions of yours already. Please wait for an answer.']);
        }

        $one = StayQuestion::query()->create(['stay_id' => $stay->id, 'user_id' => $user?->id, 'name' => $user === null ? $name : $user->name, 'email' => $user === null ? $email : null, 'words' => $words]);
        $this->toOwner($one, 'new', "{$one->firstName()} asks about {$stay->name()}");

        return $one;
    }

    public function answer(StayQuestion $one, string $words, bool $isOpen): void
    {
        $isNew = $one->answered_at === null;
        $one->update(['answer' => $words, 'is_open' => $isOpen, 'answered_at' => $one->answered_at ?? now(), 'closed_at' => null]);

        if (! $isNew) {
            return;
        }

        $who = $one->stay->user->firstName();
        $link = "/stays/{$one->stay->slug}";
        $title = "{$who} answered you";
        $letter = new Letter("{$who} answered: {$one->stay->name()}", $title, $one->firstName(), ["You asked: {$one->words}", $words, 'The answer is from the owner. SRE only advertises this property.'], button: 'See the stay', link: url($link), key: 'stays.answer');
        $one->user !== null
            ? $this->notifier->tell($one->user, new Alert(AlertKind::Stay, "stay-question.{$one->id}.answer", $title, $words, $link, $letter))
            : ($one->email === null ? null : $this->messenger->email($one->email, $letter));
    }

    /** Somebody waits since yesterday. Once, and then it is up to the owner. */
    public function look(): int
    {
        $late = StayQuestion::waiting()->with('stay.user')->whereNull('reminded_at')->where('created_at', '<', now()->subDay())->whereHas('stay', fn ($stay) => $stay->where('status', 'live'))->limit(200)->get();
        $late->each(function (StayQuestion $one): void {
            $one->update(['reminded_at' => now()]);
            $this->toOwner($one, 'again', "{$one->firstName()} still waits for your answer");
        });

        return $late->count();
    }

    private function toOwner(StayQuestion $one, string $what, string $title): void
    {
        $owner = $one->stay->user;
        $this->notifier->tell($owner, new Alert(AlertKind::Stay, "stay-question.{$one->id}.{$what}", $title, $one->words, '/host/questions', new Letter($title, $title, $owner->firstName(), [$one->stay->name(), $one->words, 'Only you can answer this. Your answer can stand on the page, so the next person need not ask.'], button: 'Answer', link: url('/host/questions'), key: 'stays.question')));
    }
}
