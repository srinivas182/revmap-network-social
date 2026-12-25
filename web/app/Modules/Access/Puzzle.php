<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * After many tries the browser solves a small sum before each new one. A person does not notice it. A machine that wants
 * to try a million times has to pay for every one. Nothing is loaded from another company, and nobody clicks on traffic lights.
 */
final class Puzzle
{
    private const MINUTES = 10;

    public function __construct(private readonly Request $request, private readonly Settings $settings, private readonly Features $features) {}

    /** @return array{task: string, bits: int}|null null when no sum is needed */
    public function ask(int $tries): ?array
    {
        if (! $this->isNeeded($tries)) {
            return null;
        }

        Cache::put('puzzle:'.($task = Str::random(32)), true, now()->addMinutes(self::MINUTES));

        return ['task' => $task, 'bits' => (int) $this->settings->get('access.puzzle-size')];
    }

    /** Each sum opens one try. */
    public function check(int $tries): void
    {
        if (! $this->isNeeded($tries)) {
            return;
        }

        $task = $this->request->input('puzzle.task');
        $answer = $this->request->input('puzzle.answer');

        if (! is_string($task) || ! is_numeric($answer) || strlen((string) $answer) > 12 || Cache::pull("puzzle:{$task}") !== true || ! self::isRight($task, (int) $answer, (int) $this->settings->get('access.puzzle-size'))) {
            throw ValidationException::withMessages(['answer' => 'Please try again.', 'email' => 'Please try again.']);
        }
    }

    /** Counts each start of a sign-in from one address. An office stays far under it, and would only wait a second. */
    public function count(): void
    {
        RateLimiter::hit($this->from(), 900);
    }

    public static function isRight(string $task, int $answer, int $bits): bool
    {
        $hash = hash('sha256', "{$task}.{$answer}", true);

        for ($at = 0; $at < $bits; $at++) {
            if ((ord($hash[intdiv($at, 8)]) >> (7 - $at % 8) & 1) === 1) {
                return false;
            }
        }

        return true;
    }

    private function isNeeded(int $tries): bool
    {
        return $this->features->enabled('access.puzzle', null) && ($tries >= (int) $this->settings->get('access.puzzle-after') || (int) RateLimiter::attempts($this->from()) > 30);
    }

    private function from(): string
    {
        return 'puzzle-from:'.sha1((string) $this->request->ip());
    }
}
