<?php

declare(strict_types=1);

namespace App\Modules\Sharing\Contracts;

/** What a picture or a reel says. Only words and photos that people may already see. */
final readonly class Post
{
    /**
     * @param  list<string>  $photos  addresses of our own photos, the best one first
     * @param  list<string>  $lines  short facts, such as the rooms
     * @param  string|null  $tag  why today, such as "Just sold"
     * @param  bool  $isAd  whoever shares it may earn, so it says so
     */
    public function __construct(public array $photos, public string $title, public string $about, public array $lines = [], public ?string $tag = null, public bool $isAd = false, public string $tune = 'warm') {}

    public function mark(): string
    {
        return hash('sha256', (string) json_encode(get_object_vars($this)));
    }
}
