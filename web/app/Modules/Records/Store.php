<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Keeps the photos and receipts of a home encrypted, in one folder that goes away with the home. */
final readonly class Store
{
    public const MOST = 400;

    public function __construct(private PictureMaker $pictures) {}

    public function add(Record $record, ?Room $room, UploadedFile $file, string $key, string $kind, ?string $by = null): Photo
    {
        $known = Photo::query()->where('key', $key)->first();

        if ($known !== null) {
            abort_unless($known->record_id === $record->id, 404);

            return $known;
        }

        abort_if($record->photos()->count() >= self::MOST, 422, 'This home has '.self::MOST.' photos and papers. Please remove some first.');
        $isPaper = $file->getMimeType() === 'application/pdf';

        if ($isPaper && $kind !== 'receipt') {
            throw ValidationException::withMessages(['photo' => 'Use a photo here. A PDF fits with a receipt.']);
        }

        try {
            // The new picture does not have the place where a phone took it.
            $bytes = $isPaper ? (string) $file->get() : $this->pictures->clean((string) $file->get(), 2000);
            $small = $isPaper ? null : $this->pictures->clean((string) $file->get(), 640);
        } catch (BadPicture) {
            throw ValidationException::withMessages(['photo' => 'We cannot read this photo.']);
        }

        $name = $isPaper ? (trim(Str::limit((string) preg_replace('/[^\pL\pN._ -]/u', '', $file->getClientOriginalName()), 130, '')) ?: 'receipt.pdf') : null;

        return $record->photos()->create(['room_id' => $room?->id, 'key' => $key, 'kind' => $kind, 'name' => $name, 'mime' => $isPaper ? 'application/pdf' : 'image/webp', 'path' => $this->keep($record, $bytes), 'small' => $small === null ? null : $this->keep($record, $small), 'by' => $by]);
    }

    /** A photo that is clean already, from a card that came from somewhere else. */
    public function keepBytes(Record $record, ?int $room, string $bytes): void
    {
        $record->photos()->create(['room_id' => $room, 'key' => (string) Str::uuid(), 'kind' => 'photo', 'mime' => 'image/webp', 'path' => $this->keep($record, $bytes), 'small' => $this->keep($record, $this->pictures->clean($bytes, 640))]);
    }

    private function keep(Record $record, string $bytes): string
    {
        Storage::disk('local')->put($path = $record->folder().'/'.Str::random(40), Crypt::encryptString($bytes));

        return $path;
    }
}
