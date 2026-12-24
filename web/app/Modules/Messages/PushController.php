<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Messages\Contracts\AlertKind;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PushController
{
    /** The phone gives its line after the person said yes to alerts. A phone that changes hands moves to the new person. */
    public function store(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'max:200', 'regex:/^Expo(nent)?PushToken\[[\w:.-]+\]$/']])['token'];
        $device = (string) $request->attributes->get('device');
        DB::transaction(function () use ($token, $device, $user): void {
            DB::table('push_lines')->where('token', $token)->where('device_id', '<>', $device)->delete();
            DB::table('push_lines')->upsert([['device_id' => $device, 'user_id' => $user->id, 'token' => $token, 'created_at' => now(), 'updated_at' => now()]], ['device_id'], ['user_id', 'token', 'updated_at']);
        });

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request): JsonResponse
    {
        DB::table('push_lines')->where('device_id', (string) $request->attributes->get('device'))->delete();

        return response()->json(['ok' => true]);
    }

    /** Which kinds make this person's phones ring. */
    public function choose(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $keys = array_column(AlertKind::cases(), 'value');
        $input = $request->validate(['push' => ['required', 'array:'.implode(',', $keys)], 'push.*' => ['boolean']])['push'];
        $old = Choices::of($user->id);
        Choices::query()->updateOrCreate(['user_id' => $user->id], ['push' => [...$old->push, ...array_map(boolval(...), $input)]]);

        return response()->json(['ok' => true]);
    }
}
