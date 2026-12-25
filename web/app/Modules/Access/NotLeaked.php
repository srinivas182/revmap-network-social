<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\Shield\Contracts\Sign;
use App\Modules\Shield\Contracts\Watch;
use App\Platform\Features\Features;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Refuses a password that is easy to guess, or that thieves already have on a list. Only the first 5 of 40 letters of its
 * fingerprint leave our server, so nobody outside learns the password or who chose it. When the list does not answer, the password is accepted.
 */
final class NotLeaked implements ValidationRule
{
    public function __construct(private readonly ?User $user = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! app(Features::class)->enabled('access.leaked-passwords', $this->user)) {
            return;
        }

        if ($this->isEasy(Str::lower($value))) {
            $fail('This is easy to guess. Three or four words that do not belong together work well.');
        } elseif ($this->isOnList($value)) {
            app(Watch::class)->note(Sign::Leaked, $this->user?->email, $this->user);
            $fail('This password is on a list that thieves use. Please choose another one.');
        }
    }

    private function isEasy(string $value): bool
    {
        $words = array_filter([...explode(' ', Str::lower((string) $this->user?->name)), Str::before(Str::lower((string) $this->user?->email), '@'), 'password', 'socialrealestate', 'realestate', 'qwerty', '123456'], fn (string $word): bool => strlen($word) > 2);
        $left = strlen((string) preg_replace('/[^a-z0-9]/', '', str_replace($words, '', (string) preg_replace('/\s/', '', $value))));

        // Hardly anything is left after the easy words, or it is the same few letters again and again.
        return $left < 6 || count(array_unique(str_split($value))) < 5;
    }

    private function isOnList(string $value): bool
    {
        $hash = strtoupper(sha1($value));
        $answer = rescue(fn (): string => Http::timeout(3)->withHeaders(['Add-Padding' => 'true'])->get('https://api.pwnedpasswords.com/range/'.substr($hash, 0, 5))->throw()->body(), '', false);

        return preg_match('/^'.substr($hash, 5).':[1-9]/m', $answer) === 1;
    }
}
