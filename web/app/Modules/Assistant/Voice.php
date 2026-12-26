<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\Assistant\Contracts\Listener;
use App\Modules\Search\Contracts\HomeLists;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Speaking instead of typing. The words come back to the box of the person; nothing is asked or done by itself. */
final readonly class Voice
{
    /** Seconds in one go. */
    public const MOST = 30;

    private const WORDS = ['Social Real Estate', 'open home', 'inspection', 'lead', 'workflow', 'vendor', 'rental application', 'price guide', 'auction', 'Socialiser', 'postcode'];

    public function __construct(private Listener $listener, private Settings $settings, private Features $features, private HomeLists $homes) {}

    public function isOn(?User $user): bool
    {
        return $this->features->enabled('assistant.voice', $user) && $this->listener->isReady() && Cache::remember('assistant.voice.spent', 60, $this->spentCents(...)) < (int) $this->settings->get('assistant.voice-limit') * 100;
    }

    /** @return string|null null when the service did not answer; empty when it heard no words */
    public function hear(string $sound, string $end, float $said): ?string
    {
        $answer = $this->listener->hear($sound, $end, [...self::WORDS, ...$this->places()]);

        if ($answer === null) {
            return null;
        }

        $seconds = (int) ceil($answer['seconds'] ?? min(self::MOST, max(1, $said)));
        DB::table('ai_voice_days')->upsert([['day' => now('Australia/Melbourne')->toDateString(), 'uses' => 1, 'seconds' => $seconds]], ['day'], ['uses' => DB::raw('ai_voice_days.uses + 1'), 'seconds' => DB::raw('ai_voice_days.seconds + excluded.seconds')]);

        Cache::forget('assistant.voice.spent');

        return mb_substr(trim((string) preg_replace('/\s+/', ' ', $answer['text'])), 0, 500);
    }

    /** @return array{uses: int, minutes: int, cents: float} this month */
    public function month(): array
    {
        $sum = DB::table('ai_voice_days')->where('day', '>=', now('Australia/Melbourne')->startOfMonth()->toDateString())->selectRaw('coalesce(sum(uses), 0) as uses, coalesce(sum(seconds), 0) as seconds')->first();
        $seconds = (int) ($sum->seconds ?? 0);

        return ['uses' => (int) ($sum->uses ?? 0), 'minutes' => (int) ceil($seconds / 60), 'cents' => $seconds / 60 * (int) $this->settings->get('assistant.voice-price') / 100];
    }

    public function spentCents(): float
    {
        return $this->month()['cents'];
    }

    /** @return list<string> suburbs where we have homes. They are the words that a machine hears wrong most */
    private function places(): array
    {
        return Cache::remember('assistant.voice.places', now()->addHours(6), fn (): array => array_map(fn (array $one): string => Str::title(str_replace('-', ' ', (string) preg_replace('/-[a-z]{2,3}-\d{4}$/', '', $one['slug']))), $this->homes->suburbs(40)));
    }
}
