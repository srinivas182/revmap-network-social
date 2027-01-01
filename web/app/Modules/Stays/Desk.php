<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Audit\Audit;
use App\Platform\Support\SafeFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The steps of a stay: a draft, a look by SRE, and then on the site. */
final readonly class Desk
{
    public function __construct(private Notifier $notifier, private SafeFiles $files, private Audit $audit, private Spot $spot, private Fees $fees) {}

    /** The stay of this person, or nothing. */
    public function mine(User $user, int $id): Stay
    {
        return Stay::query()->with('photos')->where('user_id', $user->id)->findOrFail($id);
    }

    public function start(User $user): Stay
    {
        return Stay::query()->create(['user_id' => $user->id, 'slug' => Str::lower(Str::random(12))]);
    }

    /** The owner agrees and sends it. SRE looks at every home before guests see it. */
    public function send(User $user, Stay $stay, string $name, int $version): void
    {
        $terms = Terms::now('owner');

        if ($terms['version'] !== $version) {
            throw ValidationException::withMessages(['agree' => 'The terms changed just now. Please read them again.']);
        }

        DB::transaction(function () use ($user, $stay, $name, $terms): void {
            $stay = Stay::query()->with('photos')->lockForUpdate()->findOrFail($stay->id);
            abort_unless(in_array($stay->status, ['draft', 'more'], true), 409, 'It is with SRE already.');

            if ($stay->missing() !== []) {
                throw ValidationException::withMessages(['agree' => 'Still needed: '.implode(', ', array_merge(...array_values($stay->missing()))).'.']);
            }

            Agreement::query()->create(['stay_id' => $stay->id, 'user_id' => $user->id, 'name' => $name, 'version' => $terms['version'], 'points' => $terms['points']]);
            $stay->update(['status' => 'waiting', 'sent_at' => now(), 'reason' => null]);
        });
    }

    public function decide(User $by, Stay $stay, bool $isOk, ?string $reason): void
    {
        DB::transaction(function () use ($by, $stay, $isOk, $reason): void {
            $stay = Stay::query()->where('status', 'waiting')->lockForUpdate()->findOrFail($stay->id);
            abort_if($stay->user_id === $by->id, 403, 'This is your own home. Another person must look.');
            $stay->update(['status' => $isOk ? 'live' : 'more', 'slug' => $isOk ? $this->slug($stay) : $stay->slug, 'reason' => $isOk ? null : $reason, 'decided_at' => now(), 'decided_by' => $by->id, 'live_at' => $isOk ? now() : $stay->live_at]);
            $isOk && $this->spot->mark($stay);
            $isLive = $isOk && $this->fees->begin($stay);
            $this->audit->record($isOk ? 'stay.live' : 'stay.more', "stay:{$stay->id}", reason: $reason);
            $isOk
                ? ($isLive ? $this->tell($stay, 'live', 'Your stay is on the site', ["{$stay->name()} is live. Guests can find it now.", 'You can change photos, prices and words at any time.'], 'Open my stay') : $this->tell($stay, 'pay', 'Your stay is ready', ["We looked at {$stay->name()}, and all is good.", 'Pay the first month, and guests see it at once.'], 'Open my stay'))
                : $this->tell($stay, 'more', 'We need something more', ["We looked at {$stay->name()}.", (string) $reason], 'Change it');
        });
    }

    /** A new link of a home that is live. A wrong one could send guests to a stranger, so a person looks first. */
    public function decideLinks(User $by, Stay $stay, bool $isOk, ?string $reason): void
    {
        abort_if($stay->next_links === null, 404);
        abort_if($stay->user_id === $by->id, 403, 'This is your own home. Another person must look.');
        $stay->update([...($isOk ? $stay->next_links : []), 'next_links' => null]);
        $this->audit->record($isOk ? 'stay.links-ok' : 'stay.links-refused', "stay:{$stay->id}", reason: $reason);
        $this->tell($stay, 'links', $isOk ? 'Your new link is in use' : 'Your new link is not in use', [$stay->name(), $isOk ? 'Guests go to the new link from now on.' : 'The old link stays. '.$reason], 'Open my stay');
    }

    /** Something is wrong with a home that is live. The owner changes it and sends it again. */
    public function takeOff(User $by, Stay $stay, string $reason): void
    {
        abort_unless(in_array($stay->status, ['live', 'off', 'unpaid'], true), 409, 'It is off the site already.');
        $this->fees->pause($stay);
        $stay->update(['status' => 'more', 'reason' => $reason]);
        $this->audit->record('stay.taken-off', "stay:{$stay->id}", reason: $reason);
        $this->tell($stay, 'more', 'Your stay is off the site', ["We had to take {$stay->name()} off the site.", $reason, 'Change it, and send it to us again.'], 'Change it');
    }

    public function remove(Stay $stay): void
    {
        $this->files->drop($stay->proof);
        $stay->photos->each(fn (Photo $one): ?bool => $one->delete());
        $stay->delete();
    }

    /** @param list<string> $lines */
    private function tell(Stay $stay, string $what, string $title, array $lines, string $button): void
    {
        $link = "/host/stays/{$stay->id}";
        $this->notifier->tell($stay->user, new Alert(AlertKind::Stay, "stay.{$stay->id}.{$what}.".now()->timestamp, $title, $stay->name(), $link, new Letter($title, $title, $stay->user->firstName(), $lines, button: $button, link: url($link), key: 'stays.news')));
    }

    /** The address of the page has the town and the name, and never the street. */
    private function slug(Stay $stay): string
    {
        return Str::limit(Str::slug("{$stay->title} {$stay->suburb}"), 90, '')."-{$stay->id}";
    }
}
