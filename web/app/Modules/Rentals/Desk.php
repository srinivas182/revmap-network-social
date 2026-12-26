<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Settings\Settings;
use App\Platform\Support\SafeFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Every step of an application. The page of the renter and the page of the manager ask here, so both always read the same. */
final readonly class Desk
{
    public function __construct(private OpenTimes $homes, private Notifier $notifier, private Messenger $messenger, private SafeFiles $files, private Settings $settings) {}

    /**
     * @param  array{move_on: string, months: int, people: int, may_keep: bool, code: string|null}  $wants
     */
    public function send(User $user, int $listingId, array $wants): Application
    {
        $home = $this->homes->home($listingId) ?? abort(404);

        return DB::transaction(function () use ($user, $listingId, $wants, $home): Application {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["rent.{$listingId}.{$user->id}"]);
            $renter = Renter::query()->where('user_id', $user->id)->first() ?? throw ValidationException::withMessages(['form' => 'Fill in your form first.']);

            if (Application::query()->where(['listing_id' => $listingId, 'user_id' => $user->id])->whereIn('status', Application::OPEN)->exists()) {
                throw ValidationException::withMessages(['form' => 'You applied for this home already.']);
            }

            $first = $wants['code'] === null ? null : Application::query()->where(['code' => Str::upper(trim($wants['code'])), 'listing_id' => $listingId])->whereIn('status', Application::OPEN)->first() ?? throw ValidationException::withMessages(['code' => 'We do not know this code for this home.']);
            // A copy, so a change to the form later never changes what the agent read.
            $papers = Paper::query()->where('user_id', $user->id)->orderBy('id')->get()->map(fn (Paper $one): array => ['kind' => $one->kind, 'label' => $one->label, 'file' => $this->files->copy('rentals', $one->file)])->all();
            $one = Application::query()->create(['listing_id' => $listingId, 'user_id' => $user->id, 'group_id' => $first === null ? null : ($first->group_id ?? $first->id), 'code' => $first === null ? Str::upper(Str::random(6)) : null, 'form' => [...$renter->form, 'email' => $user->email], 'papers' => array_values($papers), 'move_on' => $wants['move_on'], 'months' => $wants['months'], 'people' => $wants['people'], 'may_keep' => $wants['may_keep']]);
            $first !== null && $first->group_id === null && $first->update(['group_id' => $first->id]);
            $renter->update(['used_at' => now()]);
            $this->step($one, 'sent', null, $user->id);
            $agent = $home->agentId === null ? null : User::query()->whereKey($home->agentId)->first();
            $agent !== null && $this->notifier->tell($agent, new Alert(AlertKind::Rent, "rent.{$one->id}", "An application for {$home->fullAddress}", 'Read it, and say where it stands.', "/applications/{$one->id}"));

            return $one;
        });
    }

    /** The manager moves it on. A no always has a reason that the renter reads. */
    public function move(Application $one, string $to, ?string $reason, User $by): void
    {
        DB::transaction(function () use ($one, $to, $reason, $by): void {
            $one = Application::query()->lockForUpdate()->findOrFail($one->id);
            abort_unless($one->isOpen() && $one->status !== $to, 409, 'This application has moved on.');
            $one->update(['status' => $to, 'reason' => $to === 'declined' ? $reason : null, 'decided_at' => $to === 'declined' ? now() : null]);
            $this->step($one, $to, $to === 'declined' ? $reason : null, $by->id);
            $home = $this->homes->home($one->listing_id)->fullAddress ?? 'the home';
            $title = ['reading' => "Your application is being read: {$home}", 'short' => "You are on the short list for {$home}", 'offered' => "You can rent {$home}", 'declined' => "Not this time: {$home}"][$to];
            $words = ['reading' => 'We tell you when it moves on.', 'short' => 'We tell you when it moves on.', 'offered' => 'Say yes or no in your applications. After a yes, the agent sends you the rental agreement.', 'declined' => (string) $reason][$to];
            $this->tell($one, "{$to}", $title, $words);
        });
    }

    /** The renter takes it back, or answers an offer. */
    public function answer(Application $one, string $to, User $by): void
    {
        abort_unless($one->isOpen() && ($to === 'withdrawn' || $one->status === 'offered'), 409);
        $one->update(['status' => $to, 'decided_at' => now()]);
        $this->step($one, $to, null, $by->id);
        $home = $this->homes->home($one->listing_id);
        $agent = $home?->agentId === null ? null : User::query()->whereKey($home->agentId)->first();
        $agent !== null && $this->notifier->tell($agent, new Alert(AlertKind::Rent, "rent.{$one->id}.{$to}", $to === 'accepted' ? "{$one->name()} said yes to {$home->fullAddress}" : "{$one->name()} took the application back", $to === 'accepted' ? 'Send the rental agreement, and set the home to Let when it is signed.' : null, "/applications/{$one->id}"));
    }

    /** The home is let or off the market, so nobody waits for an answer that never comes. */
    public function close(int $listingId): void
    {
        foreach (Application::query()->with('user')->where('listing_id', $listingId)->whereIn('status', Application::OPEN)->get() as $one) {
            $one->update(['status' => 'gone', 'decided_at' => now()]);
            $this->step($one, 'gone', null, null);
            $home = $this->homes->home($listingId)->fullAddress ?? 'The home';
            $this->tell($one, 'gone', "{$home} is not for rent any more", 'Your form is still here. You can use it for the next home in one press.');
        }
    }

    /** @param list<string> $chosen such as homes.0 or people.1 */
    public function askAbout(Application $one, array $chosen, User $by): int
    {
        $sent = 0;

        foreach ($chosen as $key) {
            $who = data_get($one->form, $key);
            $kind = str_starts_with($key, 'homes') ? 'home' : 'person';

            if (! is_array($who) || blank($who['email'] ?? null) || blank($who['name'] ?? null) || $one->references->contains(fn (Reference $old): bool => $old->who['email'] === $who['email'] && $old->kind === $kind)) {
                continue;
            }

            $reference = $one->references()->create(['kind' => $kind, 'who' => ['name' => $who['name'], 'email' => $who['email']], 'token' => Str::random(40)]);
            $this->messenger->email((string) $who['email'], new Letter("{$one->name()} gave your name", 'Three quick questions', Str::before((string) $who['name'], ' '), ["{$one->name()} applied to rent a home and gave your name as someone who knows them.", 'It takes less than a minute, and you type nothing.'], button: 'Answer', link: url("/reference/{$reference->token}"), note: 'You do not have to answer. Do you not know this person? Then do nothing.', key: 'rentals.reference'));
            $sent++;
        }

        $sent > 0 && $this->step($one, 'references', null, $by->id);

        return $sent;
    }

    /** What nobody needs any more goes: the form, the papers and the answers. The steps and the numbers stay. */
    public function wipe(Application $one): void
    {
        $this->files->drop(array_column($one->papers ?? [], 'file'));
        $one->references()->delete();
        $one->update(['form' => null, 'papers' => null, 'reason' => null, 'code' => null, 'wiped_at' => now()]);
    }

    public function sweep(): int
    {
        $days = (int) $this->settings->get('rentals.delete-days');
        $keep = (int) $this->settings->get('rentals.keep-months');
        $old = Application::query()->whereNull('wiped_at')->whereNotNull('decided_at')->where(fn ($any) => $any->where(fn ($one) => $one->where('may_keep', false)->where('decided_at', '<', now()->subDays($days)))->orWhere('decided_at', '<', now()->subMonths($keep)))->limit(1000)->get();
        $old->each($this->wipe(...));

        // A form that nobody used for a long time is only a risk.
        foreach (Renter::query()->where('used_at', '<', now()->subMonths((int) $this->settings->get('rentals.form-months')))->limit(500)->get() as $renter) {
            $this->forget($renter->user_id);
        }

        return $old->count();
    }

    public function forget(int $userId): void
    {
        $papers = Paper::query()->where('user_id', $userId)->get();
        $this->files->drop(array_values($papers->map(fn (Paper $one): array => $one->file)->all()));
        Paper::query()->where('user_id', $userId)->delete();
        Renter::query()->where('user_id', $userId)->delete();
    }

    public function step(Application $one, string $step, ?string $words, ?int $by): void
    {
        $one->steps()->create(['step' => $step, 'words' => $words, 'by' => $by, 'at' => now()]);
    }

    private function tell(Application $one, string $key, string $title, string $words): void
    {
        $user = $one->user;
        $user !== null && $this->notifier->tell($user, new Alert(AlertKind::Rent, "rent.{$one->id}.{$key}", mb_substr($title, 0, 150), $words, '/renting', new Letter($title, $title, $user->firstName(), [$words], button: 'See my applications', link: url('/renting'), key: 'rentals.news')));
    }
}
