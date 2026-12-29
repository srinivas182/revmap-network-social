<?php

declare(strict_types=1);

namespace App\Modules\Papers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * One document of a home.
 *
 * @property int $id
 * @property int $listing_id
 * @property int|null $user_id
 * @property string $kind
 * @property string $name
 * @property string $path
 * @property string $mime
 * @property int $size
 * @property bool $is_public everyone can open it on the page of the home
 * @property bool $is_sent people who ask get it in their folder
 * @property CarbonImmutable $created_at
 */
final class Paper extends Model
{
    public const KINDS = ['price' => 'Price statement or price guide', 'contract' => 'Contract of sale', 'rent' => 'Rental appraisal', 'building' => 'Building report', 'pest' => 'Pest report', 'other' => 'Other'];

    /** Where each kind stands in the folder of a buyer. */
    public const TAGS = ['price' => 'appraisal', 'contract' => 'legal', 'rent' => 'appraisal', 'building' => 'building', 'pest' => 'building', 'other' => 'general'];

    protected $table = 'home_papers';

    protected $guarded = [];

    protected $attributes = ['is_public' => false, 'is_sent' => false];

    protected function casts(): array
    {
        return ['size' => 'integer', 'is_public' => 'boolean', 'is_sent' => 'boolean', 'created_at' => 'immutable_datetime'];
    }

    /** @return array<string, mixed> */
    public function toView(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'label' => self::KINDS[$this->kind] ?? 'Other', 'name' => $this->name, 'size' => $this->size, 'public' => $this->is_public, 'sent' => $this->is_sent, 'at' => $this->created_at->toIso8601String()];
    }
}
