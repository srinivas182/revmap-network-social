<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Our FTP server asks here who may come in. It keeps no accounts of its own. */
final class DoorController
{
    /** They may leave files and see their own. Nobody can take a file away from the server again. */
    private const MAY = ['list', 'upload', 'overwrite', 'create_dirs', 'rename', 'delete'];

    public function __invoke(Request $request, Box $box, Caution $caution): JsonResponse
    {
        $key = config('feeds.door_key');
        abort_unless(is_string($key) && strlen($key) >= 32 && hash_equals($key, (string) $request->query('key')), 404);
        $connection = $box->enter((string) $request->input('username'), (string) $request->input('password'));

        $connection === null || rescue(fn () => $caution->came($connection, $request));

        return $connection === null ? response()->json(['username' => ''], 403) : response()->json([
            'status' => 1, 'username' => $connection->box_user, 'home_dir' => Box::folder($connection), 'permissions' => ['/' => self::MAY],
            'max_sessions' => 10, 'quota_size' => 2 * 1024 ** 3, 'filters' => ['max_upload_file_size' => Inbox::MOST_BYTES, 'denied_protocols' => ['HTTP', 'DAV'], 'web_client' => ['write-disabled']],
        ]);
    }
}
