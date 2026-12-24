<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/** The private address a CRM sends to. It answers in a moment; the work happens later. */
final class ReceiveController
{
    public function __invoke(Request $request, Inbox $inbox, string $token): JsonResponse
    {
        $connection = Connection::query()->where('token_hash', hash('sha256', $token))->first();
        abort_if($connection === null || ! $connection->is_on, 404);

        $file = $request->file('file');
        $body = $file instanceof UploadedFile ? (string) $file->get() : $request->getContent();
        abort_if(strlen($body) > Inbox::MOST_BYTES, 413);
        abort_if(trim($body) === '', 422, 'The file is empty.');

        return response()->json(['received' => $inbox->take($body, 'https', $file instanceof UploadedFile ? $file->getClientOriginalName() : null, $connection)->id], 202);
    }
}
