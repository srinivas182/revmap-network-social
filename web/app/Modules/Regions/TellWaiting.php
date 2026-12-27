<?php

declare(strict_types=1);

namespace App\Modules\Regions;

use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Features\Features;
use Illuminate\Console\Command;

/** One email to everyone who waited for a region that is open now. */
final class TellWaiting extends Command
{
    /** In one round, so a big opening goes out over some hours and no mailbox takes it for spam. */
    private const ROUND = 1000;

    protected $signature = 'regions:tell';

    protected $description = 'Write to people who waited until we open where they are';

    public function handle(Messenger $messenger, Features $features): int
    {
        // Told a month ago: we have no reason to know them any more. Nobody waits longer than two years.
        Waiting::query()->where('told_at', '<', now()->subDays(30))->orWhere('created_at', '<', now()->subYears(2))->delete();

        if (! $features->enabled('regions.waiting') || ! $messenger->canEmail()) {
            return self::SUCCESS;
        }

        $left = self::ROUND;

        foreach (Region::query()->whereNotNull('opened_at')->orderBy('opened_at')->get() as $region) {
            foreach (Waiting::in($region)->orderBy('id')->limit($left)->get() as $one) {
                // Marked first: a second server, or a fault, never writes twice.
                if (Waiting::query()->whereKey($one->id)->whereNull('told_at')->update(['told_at' => now()]) === 1) {
                    $messenger->email($one->email, self::letter($one));
                    $left--;
                }
            }
        }

        return self::SUCCESS;
    }

    public static function letter(Waiting $one): Letter
    {
        [$words, $button, $link] = match ($one->what) {
            'sell' => ['Put your home on the site yourself, or choose an agent who does it for you.', 'Sell or rent out', '/for/sellers'], 'agent' => ['Your buyers and sellers are here now. Joining takes a few minutes.', 'Join as an agent', '/join'], default => ['Have a look at the homes, and press Alert me to hear about new ones.', 'See the homes', "/suburb/{$one->slug}"],
        };

        return new Letter("We are open in {$one->suburb}", "We are open in {$one->suburb}", 'there', ['You asked us to tell you. Today is the day.', $words, 'This is the only email. We forget your address in 30 days.'], button: $button, link: url($link), stop: url("/waiting/stop/{$one->token}"), key: 'regions.open');
    }
}
