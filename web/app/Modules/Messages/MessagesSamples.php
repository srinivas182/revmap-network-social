<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;

/** One email that is ready to change and send, so a tester does not start with an empty list. */
final class MessagesSamples implements AddsSamples, ProvidesSamples
{
    public function order(): int
    {
        return 74;
    }

    public function samples(Cast $cast): void {}

    public function add(): void
    {
        if (Edition::query()->whereNull('key')->exists()) {
            return;
        }

        Edition::query()->create(['name' => 'Open home week (sample)', 'subject' => 'Open home week starts on Saturday', 'blocks' => [
            ['type' => 'heading', 'text' => 'Open home week starts on Saturday'], ['type' => 'text', 'text' => 'Hi {first},'], ['type' => 'text', 'text' => 'Every home on Social Real Estate that opens its door next week is on **one page**. Pick a few, and we put them in your calendar.'],
            ['type' => 'list', 'text' => "See the times near you\nBook in two presses\nChange or cancel at any time"], ['type' => 'button', 'label' => 'See the open homes', 'link' => '/search'], ['type' => 'box', 'text' => "**Good to know**\nYou can take a friend with you. Just tell the agent."],
        ]]);
        Editions::forget();
    }
}
