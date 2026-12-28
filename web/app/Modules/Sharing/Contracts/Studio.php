<?php

declare(strict_types=1);

namespace App\Modules\Sharing\Contracts;

use App\Models\User;

/** Makes pictures and reels to share. It shows the real photos of a home and changes nothing in them. */
interface Studio
{
    /**
     * The post, written the way each place likes it. {link} is where the link goes.
     *
     * @param  list<string>  $points
     * @param  list<string>  $tags
     * @return array<string, string>
     */
    public function words(string $title, string $hook, string $words, string $ask, array $points, array $tags, ?string $ad, string $name): array;

    /** @param string $shape square, story or wide */
    public function picture(Post $post, string $shape): string;

    /**
     * Asks for a reel, or finds the one that was made. A reel of the same words and photos is made once.
     *
     * @return array{state: string, link: string|null} state: ready, making, failed, limit or none
     */
    public function reel(User $user, Post $post, string $link): array;
}
