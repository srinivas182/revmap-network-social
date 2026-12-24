<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Live;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Features\Features;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

final class Alerts implements Notifier
{
    public function __construct(private readonly Messenger $messenger, private readonly Live $live, private readonly Features $features) {}

    public function tell(User $user, Alert $alert): void
    {
        $choices = Choices::of($user->id);
        $email = $choices->wantsEmail($alert->kind) && $this->messenger->canEmail();
        $text = $alert->text !== null && $choices->wantsText($alert->kind) && $user->phone !== null && $user->phone_verified_at !== null && $this->messenger->canText() && $this->features->enabled('messages.texts', $user);
        $now = CarbonImmutable::now();
        $quiet = $choices->quietUntil($now->addMinutes($alert->wait));
        // Email makes no noise at night, unless they asked for quiet there too.
        $emailLater = $alert->wait > 0 || ($quiet !== null && $choices->quiet_emails);
        $textLater = $alert->wait > 0 || $quiet !== null;
        $later = ($email && $emailLater) || ($text && $textLater);
        $isNew = DB::table('alerts')->insertOrIgnore([
            'user_id' => $user->id, 'kind' => $alert->kind->value, 'key' => $alert->key, 'title' => Str::limit($alert->title, 155), 'words' => $alert->words === null ? null : Str::limit($alert->words, 290), 'link' => $alert->link,
            'by_email' => $email && $emailLater, 'by_text' => $text && $textLater, 'send_at' => $later ? ($quiet ?? $now->addMinutes($alert->wait)) : null, 'created_at' => $now,
        ]) === 1;

        if (! $isNew) {
            return;
        }

        $email && ! $emailLater && $this->messenger->email($user->email, $alert->letter ?? self::letter($user, $alert->title, $alert->words, $alert->link));
        $text && ! $textLater && $this->messenger->text((string) $user->phone, (string) $alert->text);
        $this->live->nudge([$user->id], 'alerts');
    }

    public function seen(int $userId, string $key): void
    {
        $changed = DB::table('alerts')->where('user_id', $userId)->whereNull('read_at')->when(str_ends_with($key, '.'), fn ($query) => $query->whereLike('key', addcslashes($key, '%_\\').'%', true), fn ($query) => $query->where('key', $key))->update(['read_at' => now(), 'send_at' => null]);
        $changed > 0 && $this->live->nudge([$userId], 'alerts');
    }

    /** What waited, in one email or text, however much it is. What they read in the meantime is left out. */
    public function release(): void
    {
        $due = DB::table('alerts')->whereNotNull('send_at')->where('send_at', '<=', now())->whereNull('read_at')->orderBy('id')->limit(5000)->get()->groupBy('user_id');
        $users = User::query()->whereKey($due->keys())->get()->keyBy('id');

        foreach ($due as $id => $rows) {
            // Two servers may do this at the same minute.
            if (DB::table('alerts')->whereIn('id', $rows->pluck('id'))->whereNotNull('send_at')->update(['send_at' => null]) !== $rows->count() || ($user = $users->get($id)) === null) {
                continue;
            }

            $emails = $rows->where('by_email', true);
            $texts = $rows->where('by_text', true);
            $first = $emails->first();

            if ($first !== null) {
                $this->messenger->email($user->email, $emails->count() === 1 ? self::letter($user, $first->title, $first->words, $first->link) : new Letter(
                    "{$emails->count()} things for you", "{$emails->count()} things for you", $user->firstName(), ['This came while you were away.'],
                    items: array_values($emails->take(12)->map(fn (stdClass $one): array => ['title' => (string) $one->title, 'text' => (string) $one->words, 'link' => url((string) $one->link)])->all()), button: 'See all', link: url('/alerts'),
                ));
            }

            if ($texts->isNotEmpty() && $user->phone !== null && $this->messenger->canText()) {
                $this->messenger->text($user->phone, $texts->count() === 1 ? "{$texts->firstOrFail()->title}. ".url((string) $texts->firstOrFail()->link) : "{$texts->count()} things wait for you on Social Real Estate. ".url('/alerts'));
            }
        }
    }

    private static function letter(User $user, string $title, ?string $words, string $link): Letter
    {
        return new Letter($title, $title, $user->firstName(), $words === null ? [] : [$words], button: 'Open', link: url($link), note: 'You choose what we email you, on the Alerts page.');
    }
}
