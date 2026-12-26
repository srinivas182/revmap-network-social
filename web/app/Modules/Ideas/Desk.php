<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Models\User;
use App\Modules\Assistant\Contracts\CreditGifts;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** What happens to an idea: its steps, the same one twice, and the thank-you when it is live. */
final readonly class Desk
{
    /** Credits to start with, for each level. HQ can change them. */
    public const PRIZES = ['critical' => 50, 'high' => 50, 'medium' => 25, 'low' => 10];

    /** For the wall, where nobody may read what it was about. */
    public const WORDS = ['You made Social Real Estate better for everyone. Thank you.', 'You looked closely, and now it works for everyone. Thank you.', 'People like you build this place with us. Thank you.'];

    public function __construct(private Settings $settings, private Notifier $notifier, private CreditGifts $gifts, private Audit $audit, private Features $features) {}

    public function credits(string $level): int
    {
        return (int) $this->settings->get("ideas.prize-{$level}");
    }

    /** What one person can still get this month. */
    private function left(User $user): int
    {
        $most = (int) $this->settings->get('ideas.month-most');

        return max(0, $most - (int) Thanks::query()->where('user_id', $user->id)->where('created_at', '>=', now('Australia/Melbourne')->startOfMonth()->utc())->sum('credits'));
    }

    public function score(Idea $idea, ?string $severity, ?int $helps, ?int $work): void
    {
        $idea->update(['severity' => $severity, 'helps' => $helps, 'work' => $work]);
        $this->count($idea);
        $this->audit->record('idea.scored', "idea:{$idea->id}", after: ['score' => $idea->score]);
    }

    /** More people told us the same, so it counts for more. */
    private function count(Idea $idea): void
    {
        $people = $idea->same()->unique('user_id')->count();
        $made = $idea->isIdea() ? ($idea->helps === null || $idea->work === null ? null : Score::idea($people, $idea->helps, $idea->work)) : ($idea->severity === null ? null : Score::issue($idea->severity, $people));
        $idea->update(['score' => $made['score'] ?? null, 'score_why' => $made['why'] ?? null, 'level' => $made['level'] ?? null]);
    }

    /** Everyone who told us the same moves together. */
    public function move(Idea $idea, Step $step, ?string $answer): void
    {
        $all = $idea->same();
        Idea::query()->whereKey($all->modelKeys())->update(['step' => $step->value, 'stepped_at' => now(), 'answer' => $answer, 'back_at' => null, 'back_why' => null]);
        $this->audit->record('idea.moved', "idea:{$all->firstOrFail()->id}", ['step' => $idea->step->value], ['step' => $step->value], $answer);

        if ($step->isNews()) {
            foreach ($all->unique('user_id') as $one) {
                $title = $step === Step::Planned ? 'We will build this' : 'Not now, and why';
                $one->user === null || $this->notifier->tell($one->user, new Alert(AlertKind::Idea, "idea.{$one->id}.{$step->value}", $title, $answer ?? $this->about($one), '/ideas', new Letter("{$title}: {$this->about($one)}", $title, $one->user->firstName(), [...array_filter([$step === Step::Planned ? "You told us: {$this->about($one)}. It is on our list now, and you hear from us when it is live." : "You told us: {$this->about($one)}. We looked at it, and we will not do it now.", $answer])], button: 'See your ideas', link: url('/ideas'), key: 'ideas.step')));
            }
        }
    }

    /** This is the same as an earlier one. The oldest report stays the first. */
    public function join(Idea $idea, Idea $other): void
    {
        $keys = [...$idea->same()->modelKeys(), ...$other->same()->modelKeys()];
        $first = min($idea->first_id ?? $idea->id, $other->first_id ?? $other->id);
        Idea::query()->whereKey($keys)->update(['first_id' => $first, 'like_id' => null]);
        Idea::query()->whereKey($first)->update(['first_id' => null]);
        $lead = Idea::query()->findOrFail($first);
        // The one that is further along tells where they all are.
        $step = $idea->step === Step::New ? $other : $idea;
        Idea::query()->whereKey($keys)->update(['step' => $step->step->value, 'answer' => $step->answer]);
        $this->count($lead->refresh());
        $this->audit->record('idea.joined', "idea:{$lead->id}", after: ['with' => $idea->id === $lead->id ? $other->id : $idea->id]);
    }

    /** They wrote to us, and someone was earlier. That deserves an answer too. */
    public function tellJoined(Idea $idea): void
    {
        $first = $idea->refresh()->first_id === null ? null : Idea::query()->find($idea->first_id);

        if ($first === null || $idea->user === null || $first->user_id === $idea->user_id) {
            return;
        }

        $about = $this->about($idea);
        $this->notifier->tell($idea->user, new Alert(AlertKind::Idea, "idea.{$idea->id}.joined", 'Others told us the same', $about, '/ideas', new Letter('Others told us the same', 'You are not the only one', $idea->user->firstName(), ["You told us: {$about}. Someone else told us the same, so we look after both together. It counts for more now.", 'You hear from us again when it is live.'], button: 'See where it is', link: url('/ideas'), key: 'ideas.joined')));
    }

    /** Joined by mistake. It stands alone again. */
    public function apart(Idea $idea): void
    {
        $lead = $idea->first_id === null ? null : Idea::query()->find($idea->first_id);
        $idea->update(['first_id' => null, 'like_id' => null]);
        $lead === null || $this->count($lead);
        $this->audit->record('idea.apart', "idea:{$idea->id}");
    }

    /** It is live. The first person gets the credits, and everyone else who told us gets a thank-you. */
    public function thank(Idea $idea, string $message, CarbonImmutable $on): int
    {
        $all = $idea->same();
        $level = $idea->level ?? 'low';
        $made = DB::transaction(function () use ($all, $level, $message, $on): array {
            // Two people at SRE who press at once thank only once.
            Idea::query()->whereKey($all->modelKeys())->lockForUpdate()->get();
            Idea::query()->whereKey($all->modelKeys())->update(['step' => Step::Live->value, 'stepped_at' => now(), 'level' => $level, 'live_on' => $on->toDateString()]);
            $made = [];
            $isFirst = true;

            foreach ($all->unique('user_id') as $one) {
                if ($one->user === null) {
                    continue;
                }

                // People of SRE help too. They get the thanks, and no credits.
                $credits = $isFirst && ! $one->user->is_staff ? min($this->credits($level), $this->left($one->user)) : 0;
                $atMost = $isFirst && ! $one->user->is_staff && $credits < $this->credits($level);
                $isFirst = $isFirst && $one->user->is_staff;
                $isNew = Thanks::query()->insertOrIgnore(['idea_id' => $all->firstOrFail()->id, 'user_id' => $one->user->id, 'token' => Str::lower(Str::random(10)), 'credits' => $credits, 'message' => $message, 'live_on' => $on->toDateString(), 'wall' => 'ask', 'created_at' => now()]) === 1;

                if ($isNew) {
                    $credits > 0 && $this->gifts->give($one->user, $one->agency_id, $credits, $one->agency_id === null ? 'A thank-you for your idea' : "A thank-you for the idea of {$one->user->name}");
                    $made[] = [$one, $credits, $atMost];
                }
            }

            return $made;
        });
        $this->audit->record('idea.live', "idea:{$all->firstOrFail()->id}", after: ['level' => $level, 'people' => count($made)]);

        foreach ($made as [$one, $credits, $atMost]) {
            $this->write($one, $credits, $message, $atMost);
        }

        return count($made);
    }

    /** Someone who works for free for a moment deserves more than a form letter. It names what they told us, and who thanks them. */
    private function write(Idea $idea, int $credits, string $message, bool $atMost): void
    {
        $user = $idea->user;

        if ($user === null) {
            return;
        }

        $day = $idea->created_at->setTimezone('Australia/Melbourne')->format('j F');
        $did = $idea->kind === 'idea' ? 'is live' : 'is fixed';
        $lines = [
            $idea->isPrivate() ? "On {$day} you told us in private about a security problem. It {$did}, and everyone here is safer for it." : "On {$day} you told us: “{$idea->title}”. Today it {$did}, for everyone on Social Real Estate.",
            'You did not have to write to us, and you took the time. Congratulations, and thank you.',
            $message,
            match (true) {
                $credits > 0 && $idea->agency_id !== null => "We added {$credits} AI credits to those of your agency.", $credits > 0 => "We added {$credits} AI credits to your account.",
                $atMost => 'You already have the most credits that one person can get in a month. That says a lot about how much you helped.', $user->is_staff => 'It is good to work with people who look this closely.', default => 'Someone told us the same a little earlier, so the credits went to them. That you wrote too showed us that it matters.',
            },
            $this->signature(),
        ];
        $title = "Congratulations, {$user->firstName()}. ".($idea->kind === 'idea' ? 'Your idea is live' : 'What you found is fixed');
        $this->notifier->tell($user, new Alert(AlertKind::Idea, "idea.{$idea->id}.live", $title, $message, '/ideas', new Letter($title, $title, $user->firstName(), $lines, button: 'See your thank-you', link: url('/ideas'), note: $this->features->enabled('ideas.wall', $user) ? 'May your name be on our Recognition wall? You choose on that page. We never show what it was about.' : null, key: 'ideas.live')));
    }

    /** Until a name is set, the team signs. Nobody's name goes under a letter without their yes. */
    public function signature(): string
    {
        $name = trim((string) $this->settings->get('ideas.signed-by'));

        return $name === '' ? 'The team at Social Real Estate' : $name.', '.(trim((string) $this->settings->get('ideas.signed-as')) ?: 'Social Real Estate');
    }

    /** A security problem is never named in an email. */
    private function about(Idea $idea): string
    {
        return $idea->isPrivate() ? 'a security problem' : $idea->title;
    }
}
