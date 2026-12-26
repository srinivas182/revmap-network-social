<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Modules\Assistant\Contracts\Listener;
use App\Modules\Integrations\Contracts\Credentials;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\Http;

final readonly class OpenAiListener implements Listener
{
    public function __construct(private Credentials $credentials, private Settings $settings) {}

    public function isReady(): bool
    {
        return $this->credentials->for('openai') !== null;
    }

    public function hear(string $sound, string $end, array $hints): ?array
    {
        $keys = $this->credentials->for('openai');

        if ($keys === null) {
            return null;
        }

        return rescue(function () use ($keys, $sound, $end, $hints): array {
            // Each hint stands on one line and holds none of these signs, or the service refuses all of it.
            $hints = array_values(array_filter(array_map(fn (string $one): string => trim((string) preg_replace('/[<>\r\n]+/', ' ', $one)), $hints)));
            $request = Http::timeout(30)->connectTimeout(5)->withToken($keys['api_key'])->attach('file', $sound, "sound.{$end}")->attach('languages[]', 'en');

            // The name with empty brackets each time, as the service's own library sends a list.
            foreach (array_slice($hints, 0, 60) as $hint) {
                $request->attach('keywords[]', $hint);
            }

            $answer = $request->post(self::address($this->settings).'/v1/audio/transcriptions', [
                'model' => (string) $this->settings->get('assistant.voice-model'), 'response_format' => 'json',
                'prompt' => 'Someone in Australia speaks to the assistant of a property website.',
            ])->throw()->json();

            return ['text' => trim((string) ($answer['text'] ?? '')), 'seconds' => is_numeric($answer['usage']['seconds'] ?? null) ? (float) $answer['usage']['seconds'] : null];
        });
    }

    public static function address(Settings $settings): string
    {
        return $settings->get('assistant.voice-australia') === true ? 'https://au.api.openai.com' : 'https://api.openai.com';
    }
}
