<?php

declare(strict_types=1);

namespace App\Modules\Files;

use App\Platform\Audit\Audit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What HQ sees and presses on the page of File storage. */
final class StoreController
{
    public function __construct(private readonly FarStores $stores) {}

    public function show(): JsonResponse
    {
        return response()->json([
            'isOn' => $this->stores->isOn(),
            'stores' => array_map(function (string $name): array {
                $state = StoreState::of($name);

                return ['key' => $name, 'name' => $name === 'media' ? 'Photos' : 'Private papers', ...$state->only(['files', 'copied', 'freed', 'bytes', 'wants', 'wrong']), 'doneAt' => $state->done_at?->toIso8601String()];
            }, array_keys(FarStores::DISKS)),
        ]);
    }

    public function press(Request $request, Audit $audit): RedirectResponse
    {
        $what = (string) $request->validate(['what' => ['required', Rule::in(['copy', 'free', 'back'])]])['what'];
        $wrong = match (true) {
            $what !== 'back' && ! $this->stores->isOn() => 'Switch File storage on first.',
            $what === 'back' && $this->stores->disk('media') === null => 'No store is connected.',
            $what === 'free' && StoreState::query()->whereNotNull('done_at')->whereNull('wrong')->count() < count(FarStores::DISKS) => 'First every file must be copied and compared. Press Copy all files.',
            default => null,
        };
        $wrong === null || throw ValidationException::withMessages(['store' => $wrong]);

        foreach (array_keys(FarStores::DISKS) as $name) {
            StoreState::of($name)->fill(['wants' => $what, 'wrong' => null])->save();
        }

        $audit->record("files.store-{$what}", 'files');

        return back()->with('message', 'It starts within five minutes.');
    }
}
