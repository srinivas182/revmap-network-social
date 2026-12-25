<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The screenshot of a report: without the place it was taken, encrypted, and only for its owner and SRE. */
final readonly class Pictures
{
    public function __construct(private PictureMaker $maker) {}

    /** @return array{path: string, name: string} */
    public function keep(UploadedFile $file): array
    {
        try {
            $bytes = $this->maker->clean((string) $file->get(), 1800);
        } catch (BadPicture $bad) {
            throw ValidationException::withMessages(['picture' => $bad->getMessage()]);
        }

        $path = 'ideas/'.Str::random(40);
        Storage::disk('local')->put($path, Crypt::encryptString($bytes));

        return ['path' => $path, 'name' => 'picture.webp'];
    }

    public function open(Idea $idea): Response
    {
        $bytes = $idea->picture === null ? null : Storage::disk('local')->get($idea->picture['path']);

        return $bytes === null ? abort(404) : response(Crypt::decryptString($bytes), 200, ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=3600', 'Content-Disposition' => 'inline; filename="picture.webp"']);
    }

    public function bytes(Idea $idea): ?string
    {
        $bytes = $idea->picture === null ? null : Storage::disk('local')->get($idea->picture['path']);

        return $bytes === null ? null : Crypt::decryptString($bytes);
    }

    public function drop(Idea $idea): void
    {
        $idea->picture === null || Storage::disk('local')->delete($idea->picture['path']);
    }
}
