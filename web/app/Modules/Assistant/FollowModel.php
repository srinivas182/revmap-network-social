<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\Integrations\Contracts\ServiceNotes;
use App\Platform\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * Moves to a newer model of the same family by itself. The new one must first answer a question the way we ask it,
 * so a model that works in another way never breaks the answers.
 */
final class FollowModel extends Command
{
    protected $signature = 'assistant:model';

    protected $description = 'Use the newest AI model of the same family, after it passed a test question';

    public function handle(Credentials $credentials, Settings $settings, ServiceNotes $notes, ClaudeWriter $writer): int
    {
        $key = $credentials->for('anthropic')['api_key'] ?? null;
        $now = (string) $settings->real('assistant.model');

        if ($key === null || ! $settings->real('assistant.follow-model') || preg_match('/^claude-(sonnet|haiku|opus)-/', $now, $family) !== 1) {
            return self::SUCCESS;
        }

        $models = rescue(fn (): array => Http::timeout(20)->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])
            ->get('https://api.anthropic.com/v1/models', ['limit' => 100])->throw()->json('data') ?? [], []);
        $same = collect($models)->filter(fn (array $one): bool => str_starts_with((string) ($one['id'] ?? ''), "claude-{$family[1]}-"))->sortByDesc('created_at')->values();
        $newest = $same->first();
        $mine = $same->firstWhere('id', $now);

        // Only forward. When ours is not in the list, its date is not known, so a person decides.
        if ($newest === null || $mine === null || $newest['id'] === $now || $newest['created_at'] <= $mine['created_at']) {
            return self::SUCCESS;
        }

        if ($writer->write('Answer with one short sentence.', 'Question: what is an open home?', 60, model: (string) $newest['id']) === null) {
            $notes->write('anthropic', "A newer model, {$newest['id']}, did not pass our test, so {$now} stays in use. We try again tomorrow.");

            return self::SUCCESS;
        }

        $settings->set('assistant.model', $newest['id'], 'A newer model passed our test question');
        $notes->write('anthropic', "Moved from {$now} to {$newest['id']} on ".now('Australia/Melbourne')->format('j F Y').'. Please check its two prices in the settings, so the monthly limit stays right.');

        return self::SUCCESS;
    }
}
