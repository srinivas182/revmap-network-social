<?php

declare(strict_types=1);

namespace App\Modules\Records;

use App\Models\User;
use App\Modules\Sellers\Contracts\OwnerCards;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** A card with its rooms, appliances and files goes to another person. The one before sees nothing of it any more. */
final readonly class Transfer
{
    public function __construct(private OwnerCards $cards) {}

    public function hand(Record $record, User $from, User $to): void
    {
        $disk = Storage::disk('local');
        $before = $record->folder();
        $this->cards->hand($from, $record->card_id, $to);
        $record->helpers()->update(['ends_at' => now()]);
        $record->update(['user_id' => $to->id, 'agent_id' => $from->id]);
        $after = $record->folder();

        // First a copy, then the new address in the database. The old files go last, so a stop halfway loses nothing.
        foreach ($record->photos()->get() as $photo) {
            $new = [];

            foreach (['path', 'small'] as $key) {
                if ($photo->{$key} !== null) {
                    $new[$key] = $after.'/'.basename((string) $photo->{$key});
                    $disk->copy((string) $photo->{$key}, $new[$key]);
                }
            }

            $photo->update($new);
        }

        DB::afterCommit(fn () => $disk->deleteDirectory($before));
    }
}
