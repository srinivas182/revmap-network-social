<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $token
 * @property-read User $owner
 * @property-read Collection<int, User> $people
 */
final class Folder extends Model
{
    protected $table = 'saved_folders';

    protected $guarded = [];

    protected static function booted(): void
    {
        self::creating(function (self $folder): void {
            $folder->token ??= Str::random(32);
        });
    }

    /** The folder every heart goes to, until someone makes more. */
    public static function firstOf(User $user): self
    {
        return self::query()->where('user_id', $user->id)->oldest('id')->first() ?? self::query()->create(['user_id' => $user->id, 'name' => 'Saved homes']);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function people(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'saved_folder_people');
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function openTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $any) => $any->where('user_id', $user->id)->orWhereHas('people', fn (Builder $people) => $people->whereKey($user->id)));
    }
}
