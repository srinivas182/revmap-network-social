<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Proof files: encrypted, opened only by the owner and the person at SRE who checks. */
final class Papers
{
    /**
     * @param  list<UploadedFile>  $files
     * @return list<array{path: string, name: string, mime: string, size: int}>
     */
    public function store(array $files): array
    {
        return array_map(function (UploadedFile $file): array {
            Storage::disk('local')->put($path = 'proofs/'.Str::random(40), Crypt::encryptString((string) $file->get()));

            return ['path' => $path, 'name' => Str::limit((string) preg_replace('/[^\pL\pN._ -]/u', '', $file->getClientOriginalName()), 140, '') ?: 'paper', 'mime' => (string) $file->getMimeType(), 'size' => (int) $file->getSize()];
        }, $files);
    }

    public function open(Proof $proof, int $at): Response
    {
        $file = $proof->files_gone_at === null ? ($proof->files[$at] ?? null) : null;
        abort_if($file === null, 404);

        return response(Crypt::decryptString((string) Storage::disk('local')->get($file['path'])), 200, [
            'Content-Type' => $file['mime'], 'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $file['name'], (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $file['name'])), 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function drop(Proof $proof): void
    {
        Storage::disk('local')->delete(array_column($proof->files, 'path'));
        $proof->update(['files_gone_at' => now(), 'files' => array_map(fn (array $one): array => [...$one, 'path' => ''], $proof->files)]);
    }

    /** Only needed for the decision. */
    public function dropOld(): int
    {
        $old = Proof::query()->whereNull('files_gone_at')->where('decided_at', '<', now()->subDays(30))->limit(500)->get();
        $old->each($this->drop(...));

        return $old->count();
    }
}
