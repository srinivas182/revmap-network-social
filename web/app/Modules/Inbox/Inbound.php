<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Platform\Settings\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** An answer by email lands in the same conversation. Brevo reads the email and sends it here. */
final class Inbound
{
    /** Set by Admin, such as reply.socialrealestate.ai. Until then, people answer on their private page. */
    public static function address(Thread $thread): ?string
    {
        $domain = app(Settings::class)->get('inbox.reply-domain');

        return is_string($domain) && $domain !== '' ? "r-{$thread->id}-{$thread->guestKey()}@{$domain}" : null;
    }

    public static function key(): string
    {
        return substr(hash_hmac('sha256', 'inbound', (string) config('app.key')), 0, 40);
    }

    public function __invoke(Request $request, Post $post, string $key): JsonResponse
    {
        abort_unless(hash_equals(self::key(), $key), 404);

        foreach (array_slice((array) $request->input('items', []), 0, 50) as $item) {
            $thread = is_array($item) ? $this->thread($item) : null;
            $words = is_array($item) ? $this->words($item) : null;

            // Programs answer programs for ever, so an out-of-office reply is left out.
            if ($thread !== null && $words !== null && ! $thread->is_blocked && ! $this->isAutomatic((array) $item)) {
                // The number of the email makes a second delivery the same message.
                $post->write($thread, Side::Asker, null, $words, 'mail.'.substr(hash('sha256', (string) json_encode($item['MessageId'] ?? $words)), 0, 40), byEmail: true);
            }
        }

        return response()->json(['ok' => true]);
    }

    /** @param array<mixed> $item */
    private function thread(array $item): ?Thread
    {
        foreach ([...(array) ($item['Recipients'] ?? []), ...(array) ($item['To'] ?? [])] as $one) {
            $address = is_array($one) ? ($one['Address'] ?? null) : null;

            if (is_string($address) && preg_match('/^r-(\d{1,18})-([0-9a-f]{32})@/i', $address, $part) === 1) {
                $thread = Thread::query()->whereKey((int) $part[1])->whereNotNull('guest_email')->first();

                if ($thread !== null && hash_equals($thread->guestKey(), Str::lower($part[2]))) {
                    return $thread;
                }
            }
        }

        return null;
    }

    /** @param array<mixed> $item */
    private function words(array $item): ?string
    {
        $words = $item['ExtractedMarkdownMessage'] ?? $item['RawTextBody'] ?? null;
        // What they answered to is in the conversation already.
        $words = is_string($words) ? trim((string) preg_replace('/^(>|On .{5,200} wrote:|-{2,} ?Original).*/msu', '', $words)) : '';

        return $words === '' ? null : Str::limit($words, 4000, '');
    }

    /** @param array<mixed> $item */
    private function isAutomatic(array $item): bool
    {
        $headers = array_change_key_case((array) ($item['Headers'] ?? []));
        $auto = $headers['auto-submitted'] ?? 'no';

        return (is_string($auto) && Str::lower($auto) !== 'no') || isset($headers['x-autoreply']) || isset($headers['x-auto-response-suppress']);
    }
}
