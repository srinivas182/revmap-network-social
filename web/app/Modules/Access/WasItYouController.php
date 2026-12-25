<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Locale;

/** The page behind "Was this you?". Opening it changes nothing, because mail programs open links by themselves. */
final class WasItYouController
{
    private const DAYS = 7;

    public function show(string $token): Response
    {
        $device = $this->find($token);

        return Inertia::render('access/was-this-you', ['token' => $token, 'device' => $device === null ? null : [
            'name' => $device->name, 'at' => $device->asked_at?->toIso8601String(), 'answer' => $device->answer,
            'place' => $device->country === null ? null : Locale::getDisplayRegion('-'.$device->country, 'en'),
        ]]);
    }

    public function answer(Request $request, Devices $devices, string $token): RedirectResponse
    {
        $yes = $request->validate(['yes' => ['required', 'boolean']])['yes'];
        $device = $this->find($token) ?? abort(404);
        $user = User::query()->whereKey($device->user_id)->first() ?? abort(404);

        // "No" stays "No". "Yes" can still become "No" on a second look.
        if ($device->answer !== 'no') {
            $yes ? $device->update(['answer' => 'yes']) : $devices->refuse($user, $device);
        }

        return redirect("/was-this-you/{$token}");
    }

    private function find(string $token): ?Device
    {
        return Device::query()->where('question_hash', hash('sha256', $token))->where('asked_at', '>', now()->subDays(self::DAYS))->first();
    }
}
