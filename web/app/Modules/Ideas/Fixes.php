<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Platform\Audit\Audit;
use App\Platform\Settings\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * From "it went live" to "thank you", with nobody pressing a button.
 * Each fix brings a small file, fixes/12.json, that names the idea. When a version with that file is live, we watch for a day:
 * the page must show what it should, and the fault must stay away. Only then are people thanked. If it comes back, it opens again.
 */
final readonly class Fixes
{
    public const GRACE = 10;

    private const FAILS = 3;

    public function __construct(private Desk $desk, private Audit $audit, private Settings $settings) {}

    /** @return int how many fixes are new in this version */
    public function arrive(?string $folder = null): int
    {
        $new = 0;

        foreach (File::glob(($folder ?? base_path('fixes')).'/*.json') as $file) {
            $fix = $this->read($file);
            $idea = $fix === null ? null : Idea::query()->whereKey($fix['idea'])->whereNull('first_id')->first();

            // The same file is counted once, also after it was thanked or came back.
            if ($fix === null || $idea === null || $idea->ship !== null && $idea->ship['mark'] === $fix['mark'] || in_array($idea->step, [Step::Live, Step::NotNow], true)) {
                continue;
            }

            $this->ship($idea, $fix['words'], $fix['page'], $fix['sees'], $fix['mark'], 'a new version');
            $new++;
        }

        return $new;
    }

    public function ship(Idea $idea, string $words, ?string $page, ?string $sees, string $mark, string $by): void
    {
        $all = $idea->same()->modelKeys();
        Idea::query()->whereKey($all)->update(['step' => Step::Checking->value, 'stepped_at' => now(), 'back_at' => null, 'back_why' => null]);
        $idea->refresh()->update(['ship' => ['version' => (string) config('app.version', 'local'), 'words' => $words, 'page' => $page, 'sees' => $sees, 'mark' => $mark, 'fails' => 0, 'by' => $by], 'shipped_at' => now(), 'watch_until' => now()->addHours((int) $this->settings->get('ideas.watch-hours'))]);
        $this->audit->record('idea.shipped', "idea:{$idea->id}", after: ['words' => $words, 'by' => $by]);
    }

    /** @return array{live: int, back: int} */
    public function watch(): array
    {
        $done = ['live' => 0, 'back' => 0];

        foreach (Idea::query()->where('step', Step::Checking->value)->whereNull('first_id')->whereNotNull('ship')->orderBy('id')->limit(200)->get() as $idea) {
            $wrong = $this->look($idea);

            if ($wrong !== null) {
                $done['back'] += $this->failed($idea, $wrong) ? 1 : 0;

                continue;
            }

            $ship = $idea->ship;
            $ship !== null && $ship['fails'] > 0 && $idea->update(['ship' => [...$ship, 'fails' => 0]]);

            if ($idea->watch_until?->isPast() === true) {
                $this->desk->thank($idea, Desk::WORDS[$idea->id % count(Desk::WORDS)], now('Australia/Melbourne')->startOfDay()->toImmutable());
                $done['live']++;
            }
        }

        return $done;
    }

    public function reopen(Idea $idea, string $why): void
    {
        Idea::query()->whereKey($idea->same()->modelKeys())->update(['step' => Step::Building->value, 'stepped_at' => now(), 'live_on' => null]);
        $idea->refresh()->update(['back_at' => now(), 'back_why' => mb_substr($why, 0, 250), 'watch_until' => null]);
        $this->audit->record('idea.came-back', "idea:{$idea->id}", after: ['why' => $why]);
    }

    /** One bad look can be the network. Three in a row are not. */
    private function failed(Idea $idea, string $why): bool
    {
        $ship = $idea->ship;

        if ($ship === null) {
            return false;
        }

        if ($ship['fails'] + 1 < self::FAILS) {
            $idea->update(['ship' => [...$ship, 'fails' => $ship['fails'] + 1]]);

            return false;
        }

        $this->reopen($idea, $why);

        return true;
    }

    /** @return string|null what is wrong, or null when all is well */
    private function look(Idea $idea): ?string
    {
        $page = $idea->ship['page'] ?? null;

        if ($page === null) {
            return null;
        }

        try {
            $answer = Http::timeout(20)->withUserAgent('SRE fix check')->get(url($page));
        } catch (ConnectionException) {
            return "The page {$page} did not answer.";
        }

        $sees = $idea->ship['sees'] ?? null;

        return match (true) {
            ! $answer->successful() => "The page {$page} answered with {$answer->status()}.",
            $sees !== null && ! str_contains($answer->body(), $sees) && ! str_contains($answer->body(), e($sees)) => "The page {$page} does not show “{$sees}”.",
            default => null,
        };
    }

    /** @return array{idea: int, words: string, page: string|null, sees: string|null, mark: string}|null */
    private function read(string $file): ?array
    {
        $body = (string) File::get($file);
        $data = Validator::make((array) json_decode($body, true), ['idea' => ['required', 'integer', 'min:1'], 'words' => ['required', 'string', 'max:300'], 'page' => ['nullable', 'string', 'max:200', 'regex:~^/(?!/)[^\s]*$~'], 'sees' => ['nullable', 'string', 'max:200']]);

        if ($data->fails()) {
            Log::warning('A fix file cannot be read: '.basename($file).'. '.$data->errors()->first());

            return null;
        }

        /** @var array{idea: int|string, words: string, page?: string|null, sees?: string|null} $good */
        $good = $data->validated();

        return ['idea' => (int) $good['idea'], 'words' => $good['words'], 'page' => $good['page'] ?? null, 'sees' => $good['sees'] ?? null, 'mark' => hash('xxh128', $body)];
    }
}
