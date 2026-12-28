<?php

declare(strict_types=1);

namespace App\Modules\Places;

use App\Models\User;
use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The official address file, straight from the computer of an admin. It is a gigabyte, so it comes in small pieces:
 * a line that breaks costs one piece, and tomorrow it goes on where it stopped.
 */
final class AdminAddressesController
{
    public const STATES = ['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT'];

    private const MOST_BYTES = 5 * 1024 ** 3;

    private const PIECE = 8 * 1024 ** 2;

    public function index(): Response
    {
        $last = PlaceFile::query()->latest('id')->first();

        return Inertia::render('places/addresses', [
            'total' => (int) DB::table('place_addresses')->count(), 'suburbs' => (int) DB::table('place_suburbs')->count(), 'piece' => self::PIECE,
            'states' => DB::table('place_suburbs')->selectRaw('state, sum(homes) as total')->groupBy('state')->orderByDesc('total')->pluck('total', 'state')->map(fn (mixed $one): int => (int) $one), 'all' => self::STATES,
            'file' => $last === null ? null : [...$last->only(['id', 'name', 'size', 'got', 'states', 'status', 'note']), 'at' => $last->updated_at->toIso8601String()],
        ]);
    }

    /** Starts, or goes on with the same file. Another file takes its place. */
    public function start(#[CurrentUser] User $user, Request $request, Audit $audit): JsonResponse
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:200', 'regex:/\.(zip|psv)$/i'], 'size' => ['required', 'integer', 'min:1', 'max:'.self::MOST_BYTES], 'states' => ['required', 'array', 'min:1'], 'states.*' => [Rule::in(self::STATES)],
        ], ['name.regex' => 'Choose the ZIP file from Geoscape.', 'size.max' => 'This file is larger than 5 GB. It cannot be the right one.', 'states.required' => 'Choose at least one state.']);
        $states = implode(',', array_values(array_intersect(self::STATES, $input['states'])));

        if (PlaceFile::query()->where('status', 'reading')->where('updated_at', '>', now()->subHours(3))->exists()) {
            throw ValidationException::withMessages(['name' => 'We are still reading the last file. Please wait until it is ready.']);
        }

        $same = PlaceFile::query()->where('status', 'sending')->where('name', $input['name'])->where('size', $input['size'])->latest('id')->first();

        if ($same !== null && is_file($same->path()) && filesize($same->path()) >= $same->got) {
            $same->update(['states' => $states]);

            return response()->json(['id' => $same->id, 'got' => $same->got]);
        }

        // The file, the one inside it, and room for everything else on the server.
        if (disk_free_space(storage_path('app')) < 2 * (int) $input['size'] + 4 * 1024 ** 3) {
            throw ValidationException::withMessages(['name' => 'The server has too little room for this file. Please tell the technical team.']);
        }

        PlaceFile::query()->where('status', 'sending')->get()->each(fn (PlaceFile $old) => $old->stop('failed', 'Another file took its place.'));
        $one = PlaceFile::query()->create(['user_id' => $user->id, 'name' => $input['name'], 'size' => (int) $input['size'], 'states' => $states]);
        File::ensureDirectoryExists(dirname($one->path()), 0700);
        File::put($one->path(), '');
        $audit->record('addresses.sent', 'places', after: ['file' => $one->name, 'states' => $states]);

        return response()->json(['id' => $one->id, 'got' => 0]);
    }

    /** One piece. The answer says how much is here, so a piece that came twice or not at all puts itself right. */
    public function piece(Request $request, int $id): JsonResponse
    {
        $at = (int) $request->query('at', '0');

        return DB::transaction(function () use ($request, $id, $at): JsonResponse {
            $one = PlaceFile::query()->where('status', 'sending')->lockForUpdate()->findOrFail($id);

            if ($at === $one->got) {
                $file = fopen($one->path(), 'c') ?: abort(500);
                ftruncate($file, max(0, $one->got));
                fseek($file, $one->got);
                $new = (int) stream_copy_to_stream($request->getContent(true), $file, min(self::PIECE, $one->size - $one->got));
                fclose($file);
                $one->update(['got' => $one->got + $new, 'updated_at' => CarbonImmutable::now()]);
            }

            if ($one->got === $one->size) {
                $one->update(['status' => 'reading', 'note' => null]);
                ReadPlaceFile::dispatch($one->id)->afterCommit();
            }

            return response()->json(['got' => $one->got, 'done' => $one->got === $one->size]);
        });
    }

    public function cancel(int $id): RedirectResponse
    {
        PlaceFile::query()->where('status', 'sending')->findOrFail($id)->stop('failed', 'Stopped. Nothing has changed.');

        return back()->with('message', 'Stopped.');
    }
}
