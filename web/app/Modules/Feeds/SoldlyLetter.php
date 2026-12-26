<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use Illuminate\Support\Str;

/** The two emails about a lost connection, each sent once. */
final class SoldlyLetter
{
    public static function ended(SoldlyAccount $account, Connection $connection): void
    {
        self::send($account, $connection, new Letter('Please connect Soldly again', 'Your Soldly connection has ended', self::name($account), ['Changes in Soldly do not come to Social Real Estate any more. Your homes here stay as they are.', 'To start again, sign in to Soldly once more.'], button: 'Reconnect Soldly', link: url('/crm'), key: 'feeds.soldly-ended'));
    }

    public static function lost(SoldlyAccount $account, Connection $connection): void
    {
        self::send($account, $connection, new Letter('We cannot reach Soldly', 'We cannot reach Soldly', self::name($account), ['We have had no answer from Soldly for 45 minutes. Your homes here stay as they are, and we keep trying.', 'You do not need to do anything now.'], button: 'See how it is going', link: url('/crm'), key: 'feeds.soldly-quiet'));
    }

    private static function send(SoldlyAccount $account, Connection $connection, Letter $letter): void
    {
        $email = User::query()->whereKey($account->user_id ?? $connection->user_id)->value('email');

        if ($account->told_at === null && is_string($email) && app(Messenger::class)->canEmail()) {
            app(Messenger::class)->email($email, $letter);
            $account->update(['told_at' => now()]);
        }
    }

    private static function name(SoldlyAccount $account): string
    {
        return Str::before((string) (User::query()->whereKey($account->user_id)->value('name') ?? 'there'), ' ');
    }
}
