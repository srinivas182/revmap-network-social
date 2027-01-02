<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Files\Contracts\FileStore;
use App\Platform\Features\Features;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** One photo, alone. If it fails, the listing and the other photos carry on. */
final class MakePhoto implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 120;

    /** @var list<int> */
    public array $backoff = [20, 120, 900, 3600];

    public function __construct(public readonly int $mediaId)
    {
        $this->onQueue('photos');
    }

    public function handle(PhotoFetcher $fetcher, PhotoMaker $maker, FileStore $files, Listings $listings): void
    {
        $media = Media::query()->find($this->mediaId);

        if ($media === null || $media->status === 'ready' || $media->source === null) {
            return;
        }

        $source = $media->source;
        $media->increment('tries');
        $upload = str_starts_with($source, 'upload:') ? substr($source, 7) : null;

        // From an older listing of the same home, so a photo that is taken out there stays here.
        $copy = preg_match('/^copy:([a-z]+):(.+)$/', $source, $from) === 1;

        try {
            $bytes = $copy ? ($files->get($from[1], $from[2]) ?? throw new BadPhoto('The photo of the old listing is gone.')) : ($upload === null ? $fetcher->fetch($source) : (Storage::disk('local')->get($upload) ?? throw new BadPhoto('The file was not received.')));
            $made = $maker->make($media->listing_id, $bytes);
        } catch (BadPhoto $problem) {
            $media->update(['status' => 'failed', 'error' => $problem->getMessage()]);

            return;
        }

        $media->update([...$made, 'status' => 'ready', 'error' => null]);

        // Told for the first photo and the last, not for all forty.
        $states = Media::query()->toBase()->where('listing_id', $media->listing_id)->where('kind', 'photo')->selectRaw("count(*) filter (where status = 'ready') as ready, count(*) filter (where status = 'waiting') as waiting")->first();

        if ($states !== null && ($states->ready === 1 || $states->waiting === 0)) {
            $listings->touched(Listing::query()->findOrFail($media->listing_id), ['photos']);
        }

        // The last one of a lot: now AI can look at all of them together.
        if ($upload !== null && $states?->waiting === 0 && $media->kind === 'photo' && app(Features::class)->enabled('listings.photo-rooms')) {
            NamePhotos::dispatch($media->listing_id);
        }

        if ($upload !== null) {
            Storage::disk('local')->delete($upload);
        }
    }

    public function failed(?Throwable $error): void
    {
        Media::query()->whereKey($this->mediaId)->update(['status' => 'failed', 'error' => 'We could not get this photo. We tried 5 times.']);
    }
}
