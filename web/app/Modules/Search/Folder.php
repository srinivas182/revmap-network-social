<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string $token
 * @property string|null $about
 * @property bool $is_paused only the owner sees it now
 * @property int|null $home_id the one home that SRE made this folder for
 * @property CarbonImmutable|null $shared_until after this the others see it no more, until the owner opens it again
 * @property-read User $owner
 * @property-read Collection<int, User> $people
 */
final class Folder extends Model
{
    /** What somebody may do, from least to most. The owner may do everything. */
    public const LEVELS = ['view' => 'View only', 'add' => 'View and add', 'manage' => 'Manage the folder'];

    public const KIN = ['family' => 'Family or friend', 'money' => 'Accountant or adviser', 'legal' => 'Conveyancer or solicitor', 'broker' => 'Mortgage broker or lender', 'builder' => 'Building inspector or trade', 'owner' => 'Owner, buyer or tenant', 'agent' => 'Real estate agent', 'other' => 'Other'];

    protected $table = 'saved_folders';

    protected $guarded = [];

    protected $attributes = ['about' => null, 'is_paused' => false, 'shared_until' => null, 'home_id' => null];

    protected function casts(): array
    {
        return ['is_paused' => 'boolean', 'shared_until' => 'immutable_datetime'];
    }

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
        return $this->belongsToMany(User::class, 'saved_folder_people')->withPivot(['level', 'kin', 'ends_at', 'created_at']);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function openTo(Builder $query, User $user): void
    {
        $query->where(fn (Builder $any) => $any->where('user_id', $user->id)->orWhere(fn (Builder $guest) => $guest->where('is_paused', false)->where(fn (Builder $time) => $time->whereNull('shared_until')->orWhere('shared_until', '>', now()))
            ->whereExists(fn (Query $line) => $line->from('saved_folder_people')->whereColumn('folder_id', 'saved_folders.id')->where('user_id', $user->id)->where(fn (Query $time) => $time->whereNull('ends_at')->orWhere('ends_at', '>', now())))));
    }

    /**
     * Folders where this person may put homes, notes and papers.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function addableBy(Builder $query, User $user): void
    {
        $query->openTo($user)->where(fn (Builder $any) => $any->where('user_id', $user->id)->orWhereExists(fn (Query $line) => $line->from('saved_folder_people')->whereColumn('folder_id', 'saved_folders.id')->where('user_id', $user->id)->where('level', '<>', 'view')));
    }

    /** What this person may do here: owner, manage, add or view. */
    public function levelOf(User $user): string
    {
        return $this->user_id === $user->id ? 'owner' : (string) (DB::table('saved_folder_people')->where(['folder_id' => $this->id, 'user_id' => $user->id])->value('level') ?? 'view');
    }
}
