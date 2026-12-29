<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $folder_id
 * @property int|null $listing_id
 * @property int|null $user_id
 * @property string $body
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
final class FolderNote extends Model
{
    protected $table = 'saved_folder_notes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
