<?php

declare(strict_types=1);

namespace App\Modules\People;

use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Licence and ID files: private, encrypted, and opened only by the owner or the SRE approver. */
final class Documents
{
    public function store(Check $check, string $kind, UploadedFile $file): void
    {
        $path = 'checks/'.Str::random(40);
        Storage::disk('local')->put($path, Crypt::encryptString((string) $file->get()));

        CheckDocument::query()->create([
            'check_id' => $check->id, 'kind' => $kind, 'path' => $path,
            'name' => Str::limit((string) preg_replace('/[^\pL\pN._ -]/u', '', $file->getClientOriginalName()), 140, ''),
            'mime' => (string) $file->getMimeType(), 'size' => (int) $file->getSize(),
        ]);
    }

    public function open(CheckDocument $document, bool $inPage = false): Response
    {
        return response(Crypt::decryptString((string) Storage::disk('local')->get($document->path)), 200, [
            'Content-Type' => $document->mime,
            'Content-Disposition' => HeaderUtils::makeDisposition($inPage && in_array($document->mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true) ? 'inline' : 'attachment', $document->name, (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $document->name)),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** ID files are only needed for the decision, so they go 30 days after it. */
    public function deleteOldId(): int
    {
        $old = CheckDocument::query()->where('kind', 'id')
            ->whereHas('check', fn ($check) => $check->where('decided_at', '<', now()->subDays(30)))->get();

        foreach ($old as $document) {
            Storage::disk('local')->delete($document->path);
            $document->delete();
        }

        return $old->count();
    }
}
