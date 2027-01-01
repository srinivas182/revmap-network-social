<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** What helpers added since the owner looked. The owner keeps it or takes it out, one by one or all at once. */
final readonly class News
{
    public function __construct(private Desk $desk) {}

    /** @return array{photos: int, things: int, rooms: int, by: list<string>}|null */
    public static function of(Record $record): ?array
    {
        $photos = $record->photos->where('is_new', true);
        $things = $record->things->where('is_new', true);
        $rooms = $record->rooms->whereNotNull('changed');

        return $photos->isEmpty() && $things->isEmpty() && $rooms->isEmpty() ? null : [
            'photos' => $photos->count(), 'things' => $things->count(), 'rooms' => $rooms->count(),
            'by' => array_values(array_unique(array_filter([...$photos->pluck('by')->all(), ...$things->pluck('by')->all(), ...$rooms->map(fn (Room $one): string => $one->changed['by'] ?? '')->all()]))),
        ];
    }

    public function __invoke(#[CurrentUser] User $user, Request $request, int $card): RedirectResponse
    {
        [$record] = $this->desk->open($user, $card);
        $input = $request->validate(['keep' => ['required', 'boolean'], 'what' => ['required', Rule::in(['all', 'photo', 'thing', 'room'])], 'id' => ['required_unless:what,all', 'integer']]);
        $mine = fn (string $what, int $id): bool => $input['what'] === 'all' || ($input['what'] === $what && (int) $input['id'] === $id);
        $isKept = (bool) $input['keep'];

        DB::transaction(function () use ($record, $mine, $isKept): void {
            $record->photos->where('is_new', true)->filter(fn (Photo $one): bool => $mine('photo', $one->id))->each(fn (Photo $one) => $isKept ? $one->update(['is_new' => false]) : $one->delete());
            $record->things->where('is_new', true)->filter(fn (Thing $one): bool => $mine('thing', $one->id))->each(fn (Thing $one) => $isKept ? $one->update(['is_new' => false]) : $one->delete());
            $record->rooms->whereNotNull('changed')->filter(fn (Room $one): bool => $mine('room', $one->id))->each(fn (Room $one) => $one->update([...($isKept ? [] : $one->changed['before'] ?? []), 'changed' => null]));
        });

        return back()->with('message', $isKept ? 'Kept.' : 'Taken out.');
    }
}
