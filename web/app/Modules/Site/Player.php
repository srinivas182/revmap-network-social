<?php

declare(strict_types=1);

namespace App\Modules\Site;

/** Turns the link an agent gave into a player we allow. Anything else stays a plain link. */
final class Player
{
    /** @return array{frame: string|null, link: string}|null */
    public static function from(?string $link): ?array
    {
        if ($link === null || preg_match('#^https?://#i', $link) !== 1) {
            return null;
        }

        $frame = match (true) {
            preg_match('#^https?://(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})#i', $link, $found) === 1 => "https://www.youtube-nocookie.com/embed/{$found[1]}?autoplay=1&rel=0",
            preg_match('#^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d{6,12})(?:/([a-f0-9]{6,20}))?#i', $link, $found) === 1 => "https://player.vimeo.com/video/{$found[1]}?autoplay=1&dnt=1".(isset($found[2]) ? "&h={$found[2]}" : ''),
            preg_match('#^https?://my\.matterport\.com/show/?\?(?:.*&)?m=([\w]{8,16})#i', $link, $found) === 1 => "https://my.matterport.com/show/?m={$found[1]}&play=1",
            default => null,
        };

        return ['frame' => $frame, 'link' => $link];
    }
}
