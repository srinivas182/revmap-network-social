<?php

declare(strict_types=1);

namespace App\Platform\Support;

use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Private papers of people: encrypted on disk, and never opened by a link that works for others. */
final class SafeFiles
{
    /**
     * @param  list<UploadedFile>  $files
     * @return list<array{path: string, name: string, mime: string, size: int}>
     */
    public function store(string $folder, array $files): array
    {
        return array_map(function (UploadedFile $file) use ($folder): array {
            Storage::disk('local')->put($path = "{$folder}/".Str::random(40), Crypt::encryptString((string) $file->get()));

            return ['path' => $path, 'name' => Str::limit((string) preg_replace('/[^\pL\pN._ -]/u', '', $file->getClientOriginalName()), 140, '') ?: 'paper', 'mime' => (string) $file->getMimeType(), 'size' => (int) $file->getSize()];
        }, $files);
    }

    /** @param array{path: string, name: string, mime: string, size: int} $file */
    public function open(array $file): Response
    {
        return response(Crypt::decryptString((string) Storage::disk('local')->get($file['path'])), 200, [
            'Content-Type' => $file['mime'], 'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $file['name'], (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $file['name'])), 'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * A second file with the same content, so each copy can be deleted on its own day.
     *
     * @param  array{path: string, name: string, mime: string, size: int}  $file
     * @return array{path: string, name: string, mime: string, size: int}
     */
    public function copy(string $folder, array $file): array
    {
        Storage::disk('local')->copy($file['path'], $path = "{$folder}/".Str::random(40));

        return [...$file, 'path' => $path];
    }

    /** @param list<array{path: string, name: string, mime: string, size: int}> $files */
    public function drop(array $files): void
    {
        Storage::disk('local')->delete(array_filter(array_column($files, 'path')));
    }
}
