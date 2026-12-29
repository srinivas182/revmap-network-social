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
 * @property int|null $user_id
 * @property string $path
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property string $tag
 * @property bool $is_shared everyone in the folder sees it; else only who added it, and who manages the folder
 * @property string|null $source which paper of an agent this copy is
 * @property CarbonImmutable $created_at
 * @property-read User|null $user
 */
final class FolderFile extends Model
{
    public const TAGS = ['research' => 'Research', 'appraisal' => 'Appraisal', 'legal' => 'Legal', 'money' => 'Financial', 'building' => 'Building and pest', 'general' => 'General'];

    public $timestamps = false;

    protected $table = 'saved_folder_files';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['size' => 'integer', 'is_shared' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
