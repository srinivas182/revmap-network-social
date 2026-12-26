<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Messages\Contracts\AlertKind;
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
        // Two of three made-up members said yes to news, so campaigns have someone to write to.
        foreach (User::query()->where('email', 'like', '%'.Cast::DOMAIN)->where('is_group', false)->whereNotIn('id', Choices::query()->select('user_id'))->orderBy('id')->pluck('id') as $at => $id) {
            Choices::query()->create(['user_id' => $id, 'email' => [AlertKind::News->value => $at % 3 !== 2]]);
        }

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
