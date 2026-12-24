<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Models\User;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use Illuminate\Support\Str;

/** Emails about an advert, to the person who bought it. */
final class Desk
{
    public function __construct(private readonly Messenger $messenger) {}

    public function tell(Advert $advert, string $title, string $words, string $button, string $link = '/my-adverts'): void
    {
        $user = $advert->user_id === null ? null : User::query()->whereKey($advert->user_id)->first();
        $user === null || $this->write($user, $title, $words, $button, $link);
    }

    public function write(User $user, string $title, string $words, string $button, string $link): void
    {
        if ($this->messenger->canEmail()) {
            $this->messenger->email($user->email, new Letter($title, $title, Str::before($user->name, ' '), [$words], button: $button, link: url($link)));
        }
    }
}
