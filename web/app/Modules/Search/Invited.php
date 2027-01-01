<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use stdClass;

/** Folders that wait for the yes of this person. Only for an email that they proved is theirs. */
final class Invited
{
    public static function query(User $user): Builder
    {
        return DB::table('saved_folder_invites')->where('saved_folder_invites.email', $user->email_verified_at === null ? '' : Str::lower($user->email))->where('saved_folder_invites.expires_at', '>', now());
    }

    /** @return list<array{id: int, folder: string, by: string}> */
    public static function of(User $user): array
    {
        return array_values(self::query($user)->join('saved_folders', 'saved_folders.id', '=', 'folder_id')->join('users', 'users.id', '=', 'by_id')->orderBy('saved_folder_invites.id')->limit(10)->get(['saved_folder_invites.id', 'saved_folders.name as folder', 'users.name as by'])->map(fn (stdClass $one): array => ['id' => (int) $one->id, 'folder' => (string) $one->folder, 'by' => (string) $one->by])->all());
    }
}
