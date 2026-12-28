<?php

declare(strict_types=1);

namespace App\Modules\Mailbox;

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

/** Files in a mail: encrypted, and opened only by the people who have the mail. */
final readonly class MailFiles
{
    public const RULES = ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'];

    public const MOST = 5;

    public function __construct(private PictureMaker $pictures) {}

    /** @param list<UploadedFile> $files */
    public function add(Mail $mail, array $files): void
    {
        foreach ($files as $file) {
            $name = trim(Str::limit((string) preg_replace('/[^\pL\pN._ -]/u', '', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)), 120, '')) ?: 'file';
            $isPaper = $file->getMimeType() === 'application/pdf';

            try {
                // A phone writes where a photo was taken inside the file. The new picture does not have it.
                $bytes = $isPaper ? (string) $file->get() : $this->pictures->clean((string) $file->get(), 1800);
            } catch (BadPicture $bad) {
                throw ValidationException::withMessages(['files' => $bad->getMessage()]);
            }

            $path = 'mails/'.Str::random(40);
            Storage::disk('local')->put($path, Crypt::encryptString($bytes));
            $mail->files()->create(['path' => $path, 'name' => $name.($isPaper ? '.pdf' : '.webp'), 'mime' => $isPaper ? 'application/pdf' : 'image/webp', 'size' => strlen($bytes)]);
        }
    }

    public function open(MailFile $file): Response
    {
        $bytes = Storage::disk('local')->get($file->path) ?? abort(404);

        return response(Crypt::decryptString($bytes), 200, [
            'Content-Type' => $file->mime, 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => HeaderUtils::makeDisposition($file->mime === 'image/webp' ? 'inline' : 'attachment', $file->name, (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $file->name)),
        ]);
    }

    /** @param Collection<int, MailFile> $files */
    public function drop(Collection $files): void
    {
        Storage::disk('local')->delete($files->pluck('path')->all());
        MailFile::query()->whereKey($files->modelKeys())->delete();
    }
}
