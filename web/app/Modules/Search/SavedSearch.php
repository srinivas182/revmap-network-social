<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property array<string, mixed> $filters
 * @property string $often
 * @property string $market
 * @property CarbonImmutable|null $sent_at
 * @property-read User $user
 */
final class SavedSearch extends Model
{
    public const OFTEN = ['instant' => 'As they come', 'daily' => 'Once a day', 'weekly' => 'Once a week', 'never' => 'No emails'];

    /** An alert for half of Australia helps nobody. */
    public const MOST = 5000;

    protected $table = 'saved_searches';

    protected $guarded = [];

    protected $hidden = ['places'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'sent_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wanted(): Filters
    {
        return Filters::from($this->filters);
    }
}
