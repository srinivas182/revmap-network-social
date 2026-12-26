<?php

declare(strict_types=1);

namespace App\Modules\Adverts;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;

/** News about an advert, to the person who bought it. */
final class Desk
{
    public function __construct(private readonly Notifier $notifier) {}

    public function tell(Advert $advert, string $title, string $words, string $button, string $link = '/my-adverts'): void
    {
        $user = $advert->user_id === null ? null : User::query()->whereKey($advert->user_id)->first();
        $user === null || $this->write($user, $title, $words, $button, $link);
    }

    public function write(User $user, string $title, string $words, string $button, string $link): void
    {
        // The same words on the same day are the same news.
        $this->notifier->tell($user, new Alert(AlertKind::Advert, 'advert.'.substr(md5($title.$words.$link), 0, 16).'.'.today()->format('ymd'), $title, $words, $link, new Letter($title, $title, $user->firstName(), [$words], button: $button, link: url($link), key: 'adverts.news')));
    }
}
