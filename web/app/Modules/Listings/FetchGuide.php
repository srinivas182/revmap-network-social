<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Files\Contracts\FileStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

/** Gets the price guide that a CRM names. The home goes on without it when that fails. */
final class FetchGuide implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [60, 900, 3600];

    public function __construct(public readonly int $listingId, public readonly string $url)
    {
        $this->onQueue('photos');
    }

    public function handle(PhotoFetcher $fetcher, FileStore $files, Listings $listings): void
    {
        $listing = Listing::query()->find($this->listingId);

        if ($listing === null || ($listing->guide['source'] ?? null) === $this->url) {
            return;
        }

        $bytes = $fetcher->fetch($this->url);

        if (! str_starts_with($bytes, '%PDF') || strlen($bytes) > 10 * 1024 * 1024) {
            throw new RuntimeException('The price guide is not a PDF under 10 MB.');
        }

        $listings->keepGuide($listing, $bytes, 'Price guide.pdf', $files, null, $this->url);
    }
}
