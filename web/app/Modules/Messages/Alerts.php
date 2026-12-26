<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Groups\Contracts\GroupAccounts;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Live;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Events\EventRecorder;
use App\Platform\Features\Features;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class Alerts implements Notifier
{
    public function __construct(private readonly Messenger $messenger, private readonly Live $live, private readonly Features $features, private readonly Push $push, private readonly GroupAccounts $groups, private readonly EventRecorder $events) {}

    public function tell(User $user, Alert $alert): void
    {
        if ($user->is_group) {
            foreach ($this->groups->managers($user->id) as $one) {
                $title = "{$user->name}: {$alert->title}";
                $this->tell($one, new Alert($alert->kind, "group.{$user->id}.{$alert->key}", $title, $alert->words, '/group', $alert->letter?->for($one->firstName(), 'Open your group', url('/group')), $alert->text, $alert->wait, $alert->isEmailed));
            }

            return;
        }

        $choices = Choices::of($user->id);
        $email = ! $alert->isEmailed && $choices->wantsEmail($alert->kind) && $this->messenger->canEmail();
        $text = $alert->text !== null && $choices->wantsText($alert->kind) && $user->phone !== null && $user->phone_verified_at !== null && $this->messenger->canText() && $this->features->enabled('messages.texts', $user);
        $now = CarbonImmutable::now();
        $soon = $alert->wait > 0 ? $now->addMinutes($alert->wait) : null;
        $quiet = $choices->quietUntil($soon ?? $now);
        // Email makes no noise at night, unless they asked for quiet there too.
        $emailAt = $choices->quiet_emails ? ($quiet ?? $soon) : $soon;
        $textAt = $quiet ?? $soon;
        // A phone in the hand rings at once, also for a chat. At night it waits for the morning.
        $push = $choices->wantsPush($alert->kind) && $this->push->reaches($user);
        $pushAt = $choices->quietUntil($now);

        if ($alert->kind === AlertKind::Chat || $alert->kind === AlertKind::Support) {
            // One conversation is one line in the list. What they have read makes room for what is new.
            DB::table('alerts')->where('user_id', $user->id)->whereNotNull('read_at')->whereLike('key', addcslashes(Str::beforeLast($alert->key, '.'), '%_\\').'.%', true)->delete();
        }

        $isNew = DB::table('alerts')->insertOrIgnore([
            'user_id' => $user->id, 'kind' => $alert->kind->value, 'key' => $alert->key, 'title' => Str::limit($alert->title, 155), 'words' => $alert->words === null ? null : Str::limit($alert->words, 290), 'link' => $alert->link,
            'email_at' => $email ? $emailAt : null, 'text_at' => $text ? $textAt : null, 'push_at' => $push ? $pushAt : null, 'created_at' => $now,
        ]) === 1;

        if (! $isNew) {
            return;
        }

        // What a workflow does never starts another one, so nothing goes round in a circle.
        if (! Context::has('workflow') && $alert->kind->isAskedFor() && $alert->kind !== AlertKind::Flow) {
            $this->events->record(new Told($user->id, $alert->kind->value, $alert->key, Str::limit($alert->title, 155), $alert->link));
        }

        $email && $emailAt === null && $this->messenger->email($user->email, $alert->letter ?? self::letter($user, $alert->title, $alert->words, $alert->link));
        $text && $textAt === null && $this->messenger->text((string) $user->phone, (string) $alert->text);
        $push && $pushAt === null && $this->push->send($user->id, $alert->title, $alert->link, $alert->kind->value);
        $this->live->nudge([$user->id], 'alerts');
    }

    public function isUnread(int $userId, string $key): bool
    {
        return DB::table('alerts')->where(['user_id' => $userId, 'key' => $key])->whereNull('read_at')->exists();
    }

    public function seen(int $userId, string $key): void
    {
        $changed = DB::table('alerts')->where('user_id', $userId)->whereNull('read_at')->when(str_ends_with($key, '.'), fn ($query) => $query->whereLike('key', addcslashes($key, '%_\\').'%', true), fn ($query) => $query->where('key', $key))->update(['read_at' => now(), 'email_at' => null, 'text_at' => null, 'push_at' => null]);
        $changed > 0 && $this->live->nudge([$userId], 'alerts');
    }

    /** What waited, in one email or text, however much it is. What they read in the meantime is left out. */
    public function release(): void
    {
        $this->releasePush();

        foreach ($this->due('email_at') as [$user, $rows]) {
            $first = $rows->firstOrFail();
            $this->messenger->email($user->email, $rows->count() === 1 ? self::letter($user, $first->title, $first->words, $first->link) : new Letter(
                "{$rows->count()} things for you", "{$rows->count()} things for you", $user->firstName(), ['This came while you were away.'],
                items: array_values($rows->take(12)->map(fn (stdClass $one): array => ['title' => (string) $one->title, 'text' => (string) $one->words, 'link' => url((string) $one->link)])->all()), button: 'See all', link: url('/alerts'),
                key: 'alerts.many',
            ));
        }

        foreach ($this->due('text_at') as [$user, $rows]) {
            $first = $rows->firstOrFail();
            $user->phone !== null && $this->messenger->canText() && $this->messenger->text($user->phone, $rows->count() === 1 ? "{$first->title}. ".url((string) $first->link) : "{$rows->count()} things wait for you on Social Real Estate. ".url('/alerts'));
        }
    }

    private function releasePush(): void
    {
        foreach ($this->due('push_at') as [$user, $rows]) {
            $first = $rows->firstOrFail();
            $rows->count() === 1 ? $this->push->send($user->id, (string) $first->title, (string) $first->link, (string) $first->kind) : $this->push->send($user->id, "{$rows->count()} things came while you were away", '/alerts');
        }
    }

    /** @return iterable<array{User, Collection<int, stdClass>}> */
    private function due(string $column): iterable
    {
        $due = DB::table('alerts')->where($column, '<=', now())->whereNull('read_at')->orderBy('id')->limit(5000)->get()->groupBy('user_id');

        foreach (User::query()->whereKey($due->keys())->get() as $user) {
            $rows = $due->get($user->id, collect());

            // Two servers may do this at the same minute.
            if (DB::table('alerts')->whereIn('id', $rows->pluck('id'))->whereNotNull($column)->update([$column => null]) === $rows->count()) {
                yield [$user, $rows];
            }
        }
    }

    private static function letter(User $user, string $title, ?string $words, string $link): Letter
    {
        return new Letter($title, $title, $user->firstName(), $words === null ? [] : [$words], button: 'Open', link: url($link), note: 'You choose what we email you, on the Alerts page.', key: 'alerts.one');
    }
}
