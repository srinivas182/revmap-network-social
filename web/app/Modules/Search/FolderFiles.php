<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** The papers of a folder: encrypted, never under a public address. */
final readonly class FolderFiles
{
    public const RULES = ['required', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'];

    public const MOST = 50;

    public function __construct(private PictureMaker $pictures) {}

    public function add(Folder $folder, User $by, UploadedFile $file, string $name, string $tag, bool $isShared): void
    {
        if (FolderFile::query()->where('folder_id', $folder->id)->count() >= self::MOST) {
            throw ValidationException::withMessages(['file' => 'A folder holds '.self::MOST.' documents. Please remove one first.']);
        }

        $isPaper = $file->getMimeType() === 'application/pdf';

        try {
            // A phone writes inside a photo where it was taken. The new picture does not have it.
            $bytes = $isPaper ? (string) $file->get() : $this->pictures->clean((string) $file->get(), 2400);
        } catch (BadPicture $bad) {
            throw ValidationException::withMessages(['file' => $bad->getMessage()]);
        }

        $path = 'folders/'.Str::random(40);
        Storage::disk('local')->put($path, Crypt::encryptString($bytes));
        $clean = trim(Str::limit((string) preg_replace(['/\.(pdf|jpe?g|png|webp)$/i', '/[^\pL\pN._ -]/u'], '', $name), 120, '')) ?: 'Document';
        FolderFile::query()->create(['folder_id' => $folder->id, 'user_id' => $by->id, 'path' => $path, 'name' => $clean.($isPaper ? '.pdf' : '.webp'), 'mime' => $isPaper ? 'application/pdf' : 'image/webp', 'size' => strlen($bytes), 'tag' => $tag, 'is_shared' => $isShared, 'created_at' => now()]);
    }

    /**
     * A copy of a paper that is encrypted already. It stays when the agent changes theirs, so nobody loses what they read.
     *
     * @param  array{source: string, name: string, mime: string, size: int, bytes: string, tag: string}  $one
     */
    public function copy(Folder $folder, User $by, array $one): void
    {
        $path = 'folders/'.Str::random(40);
        Storage::disk('local')->put($path, $one['bytes']);
        FolderFile::query()->create(['folder_id' => $folder->id, 'user_id' => $by->id, 'path' => $path, 'name' => $one['name'], 'mime' => $one['mime'], 'size' => $one['size'], 'tag' => $one['tag'], 'is_shared' => true, 'source' => $one['source'], 'created_at' => now()]);
    }

    public function open(FolderFile $file): Response
    {
        $bytes = Storage::disk('local')->get($file->path) ?? abort(404);

        return response(Crypt::decryptString($bytes), 200, [
            'Content-Type' => $file->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $file->name, (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $file->name)),
        ]);
    }

    public function drop(FolderFile $file): void
    {
        $file->delete();
        Storage::disk('local')->delete($file->path);
    }

    /** Before a folder goes: the database forgets its papers by itself, the disk does not. */
    public function dropAll(Folder $folder): void
    {
        Storage::disk('local')->delete(FolderFile::query()->where('folder_id', $folder->id)->pluck('path')->all());
        FolderFile::query()->where('folder_id', $folder->id)->delete();
    }
}
