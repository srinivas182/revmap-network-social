<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

final class VoiceController
{
    /** What the browsers record, by what is really in the file. Safari records mp4, the others webm or ogg. */
    private const ENDS = ['audio/webm' => 'webm', 'video/webm' => 'webm', 'audio/ogg' => 'ogg', 'video/ogg' => 'ogg', 'application/ogg' => 'ogg', 'audio/mp4' => 'mp4', 'video/mp4' => 'mp4', 'audio/x-m4a' => 'm4a', 'audio/x-wav' => 'wav', 'audio/wav' => 'wav'];

    public function __invoke(#[CurrentUser] ?User $user, Request $request, Voice $voice): JsonResponse
    {
        abort_unless($voice->isOn($user), 404);
        // Thirty seconds of speech is far below this, also from an iPhone.
        $request->validate(['sound' => ['required', 'file', 'max:900'], 'seconds' => ['required', 'numeric', 'min:0', 'max:40']], ['sound.*' => 'That was too long. Please say it in under 30 seconds.', 'seconds.*' => 'That was too long. Please say it in under 30 seconds.']);
        $file = $request->file('sound');
        $end = $file instanceof UploadedFile ? (self::ENDS[(string) $file->getMimeType()] ?? null) : null;
        $end === null && throw ValidationException::withMessages(['sound' => 'We cannot read this sound. Please type it.']);
        $words = $voice->hear((string) $file->get(), $end, (float) $request->input('seconds'));

        return match ($words) {
            null => throw ValidationException::withMessages(['sound' => 'We could not hear you just now. Please try again, or type it.']),
            '' => throw ValidationException::withMessages(['sound' => 'We heard no words. Please speak a little louder.']),
            default => response()->json(['words' => $words])->header('Cache-Control', 'no-store'),
        };
    }
}
