<?php

declare(strict_types=1);

namespace App\Modules\Reviews;

use App\Models\User;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\PublicPeople;
use App\Platform\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Writes, answers and decides. Nobody can change what someone else wrote. */
final readonly class Desk
{
    public function __construct(private Check $check, private PublicHomes $homes, private Notifier $notifier, private Messenger $messenger, private Audit $audit, private PublicPeople $people) {}

    /** @param array{stars: int, good: list<string>, again: bool|null, words: string|null, name: string} $input */
    public function write(Ask $ask, array $input): Review
    {
        $home = $ask->listing_id === null ? null : $this->homes->find($ask->listing_id);
        $review = $ask->review ?? new Review(['ask_id' => $ask->id, 'agent_id' => $ask->agent_id]);
        $isNew = ! $review->exists;
        $why = $this->check->why($input['words']) ?? $this->check->why($input['name']);
        $review->fill([
            'person_id' => $ask->person_id, 'listing_id' => $ask->listing_id, 'how' => $ask->how, 'is_invited' => $ask->invited_by !== null, 'name' => self::short($input['name']), 'suburb' => $home === null ? $review->suburb : $home->suburb,
            'stars' => $input['stars'], 'good' => $input['good'], 'again' => $input['again'], 'words' => $input['words'],
            // What SRE took off stays off until SRE has read the new words.
            'why' => $why ?? ($review->status === 'off' ? 'It was off before. They wrote it again.' : null), 'changed_at' => $isNew ? null : now(),
        ]);
        $review->status = $review->why === null ? 'live' : 'waiting';
        $review->save();
        $review->status === 'live' && $this->tellAgent($review, $isNew);

        return $review;
    }

    public function reply(Review $review, string $words): void
    {
        $review->update(['reply' => $words, 'replied_at' => now(), 'reply_waits' => $this->check->why($words) !== null]);
        $review->reply_waits || $this->tellWriter($review);
    }

    public function complain(Review $review, User $user, string $reason, ?string $words): void
    {
        $review->complaints()->firstOrCreate(['user_id' => $user->id, 'status' => 'open'], ['by_agent' => $user->id === $review->agent_id, 'reason' => $reason, 'words' => $words]);
    }

    /** A person at SRE says if the review, and the answer to it, may be read. */
    public function decide(Review $review, User $by, bool $isLive, string $reason): void
    {
        DB::transaction(function () use ($review, $by, $isLive, $reason): void {
            $before = $review->only(['status', 'reply_waits']);
            $wasLive = $review->status === 'live';
            $review->update(['status' => $isLive ? 'live' : 'off', 'why' => $isLive ? null : $reason, 'decided_by' => $by->id, 'decided_at' => now(), 'reply_waits' => false]);
            $open = $review->complaints()->where('status', 'open')->get();
            $open->each(fn (Complaint $one) => $one->update(['status' => $isLive ? 'kept' : 'off', 'answer' => $reason, 'decided_by' => $by->id, 'decided_at' => now()]));
            $this->audit->record('reviews.decide', "reviews:{$review->id}", $before, ['status' => $review->status, 'reason' => $reason]);
            $isLive && ! $wasLive && $this->tellAgent($review, true);

            foreach ($open as $one) {
                $user = User::query()->find($one->user_id);
                $user === null || $this->notifier->tell($user, new Alert(AlertKind::Review, "complaint.{$one->id}", $isLive ? 'The review stays' : 'The review is gone', $reason, $one->by_agent ? '/reviews' : $this->page($review->agent_id)));
            }

            $writer = $review->person_id === null ? null : User::query()->find($review->person_id);
            $isLive || $writer === null || $this->notifier->tell($writer, new Alert(AlertKind::Review, "review.off.{$review->id}.{$review->decided_at?->timestamp}", 'Your review is not on the site', "{$reason} You can change it.", '/reviews'));
        });
    }

    /** The email that asks for a review, once and then one reminder. */
    public function send(Ask $ask, bool $isAgain): void
    {
        $address = $ask->person->email ?? $ask->email;
        $home = $ask->listing_id === null ? null : $this->homes->find($ask->listing_id);
        $agent = $ask->agent->name;
        $ask->update($isAgain ? ['reminded_at' => now()] : ['sent_at' => now()]);
        $address === null || $this->messenger->email($address, new Letter(
            "How was {$agent}?", "How was {$agent}?", Str::before($ask->who(), ' '),
            [($home === null ? "You dealt with {$agent}." : "You dealt with {$agent} at ".$home->card['address'].'.').' How did it go? It takes one minute.', 'Good or bad, your words help the next person to choose. We show your first name and one letter.'],
            button: 'Write a review', link: url("/review/{$ask->token}"), note: $ask->invited_by === null ? 'We ask everyone who sold, bought or rented, and not only happy people.' : "{$agent} gave us your email to ask you this.", stop: url("/review/{$ask->token}/stop"), key: 'reviews.ask',
        ));
    }

    private function tellAgent(Review $review, bool $isNew): void
    {
        $stars = "{$review->stars} ".($review->stars === 1 ? 'star' : 'stars');
        $title = $isNew ? "{$review->name} gave you {$stars}" : "{$review->name} changed their review to {$stars}";
        $this->notifier->tell($review->agent, new Alert(AlertKind::Review, "review.{$review->id}.".($review->changed_at->timestamp ?? 0), $title, $review->words === null ? 'They wrote no words.' : Str::limit($review->words, 200), '/reviews', new Letter($title, $title, $review->agent->firstName(), [$review->words ?? 'They wrote no words.', 'A short and friendly answer helps, also after a hard review.'], button: 'Answer it', link: url('/reviews'), key: 'reviews.new')));
    }

    private function tellWriter(Review $review): void
    {
        $writer = $review->person_id === null ? null : User::query()->find($review->person_id);
        $writer === null || $this->notifier->tell($writer, new Alert(AlertKind::Review, "review.reply.{$review->id}.{$review->replied_at?->timestamp}", "{$review->agent->name} answered your review", Str::limit((string) $review->reply, 200), $this->page($review->agent_id)));
    }

    private function page(int $agentId): string
    {
        $agent = $this->people->agents([$agentId])[$agentId] ?? null;

        return $agent === null ? '/agents' : "/agent/{$agent['slug']}#review";
    }

    /** Bella Brown is Bella B. */
    public static function short(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return Str::limit(Str::ucfirst($parts[0] ?? 'Someone'), 40, '').(count($parts) > 1 ? ' '.Str::upper(mb_substr((string) end($parts), 0, 1)).'.' : '');
    }
}
