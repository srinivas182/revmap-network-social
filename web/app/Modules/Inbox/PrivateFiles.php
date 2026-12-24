<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Files in a conversation: encrypted, and opened only by the people in it. */
final class PrivateFiles
{
    public const RULES = ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'];

    public function __construct(private readonly PictureMaker $pictures) {}

    /**
     * Read before the message is saved, so a bad file stops it.
     *
     * @param  list<UploadedFile>  $files
     * @return list<array{bytes: string, name: string, mime: string}>
     */
    public function read(array $files): array
    {
        return array_map(function (UploadedFile $file): array {
            $name = trim(Str::limit((string) preg_replace('/[^\pL\pN._ -]/u', '', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 120, '')) ?: 'file';

            if ($file->getMimeType() === 'application/pdf') {
                return ['bytes' => (string) $file->get(), 'name' => "{$name}.pdf", 'mime' => 'application/pdf'];
            }

            try {
                // A phone writes where a photo was taken inside the file. The new picture does not have it.
                return ['bytes' => $this->pictures->clean((string) $file->get(), 1800), 'name' => "{$name}.webp", 'mime' => 'image/webp'];
            } catch (BadPicture $bad) {
                throw ValidationException::withMessages(['files' => $bad->getMessage()]);
            }
        }, $files);
    }

    /** @param list<array{bytes: string, name: string, mime: string}> $files */
    public function keep(Message $message, array $files): void
    {
        foreach ($files as $file) {
            $path = 'talks/'.Str::random(40);
            Storage::disk('local')->put($path, Crypt::encryptString($file['bytes']));
            MessageFile::query()->create(['message_id' => $message->id, 'path' => $path, 'name' => $file['name'], 'mime' => $file['mime'], 'size' => strlen($file['bytes'])]);
        }
    }

    public function open(MessageFile $file): Response
    {
        $bytes = Storage::disk('local')->get($file->path) ?? abort(404);

        return response(Crypt::decryptString($bytes), 200, [
            'Content-Type' => $file->mime, 'Cache-Control' => 'private, max-age=3600',
            'Content-Disposition' => HeaderUtils::makeDisposition($file->mime === 'image/webp' ? 'inline' : 'attachment', $file->name, (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $file->name)),
        ]);
    }

    /** @param Collection<int, MessageFile> $files */
    public function drop(Collection $files): void
    {
        Storage::disk('local')->delete($files->pluck('path')->all());
        MessageFile::query()->whereKey($files->modelKeys())->delete();
    }
}
