<?php

declare(strict_types=1);

namespace App\Modules\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A report as it was on the day someone made it.
 *
 * @property int $id
 * @property string $kind
 * @property string $title
 * @property int $user_id
 * @property int|null $agency_id
 * @property array<string, mixed> $sheet
 * @property string|null $token
 * @property CarbonImmutable|null $shared_until
 * @property int $opened
 * @property CarbonImmutable|null $opened_at
 * @property CarbonImmutable $created_at
 */
final class Made extends Model
{
    public const KINDS = ['price' => 'Price report', 'home' => 'Home report', 'team' => 'Team report', 'me' => 'My results'];

    /** Names and numbers of colleagues stay in the office. */
    public const MAY_SHARE = ['price', 'home'];

    public const UPDATED_AT = null;

    protected $table = 'made_reports';

    protected $guarded = [];

    protected $attributes = ['token' => null, 'shared_until' => null, 'opened' => 0, 'opened_at' => null];

    protected function casts(): array
    {
        return ['sheet' => 'array', 'shared_until' => 'immutable_datetime', 'opened_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return array<string, mixed> */
    public function card(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'label' => self::KINDS[$this->kind], 'title' => $this->title, 'at' => $this->created_at->toIso8601String(), 'mayShare' => in_array($this->kind, self::MAY_SHARE, true), 'link' => $this->isShared() ? url("/report/{$this->token}") : null, 'until' => $this->shared_until?->toIso8601String(), 'opened' => $this->opened, 'openedAt' => $this->opened_at?->toIso8601String()];
    }

    public function isShared(): bool
    {
        return $this->token !== null && $this->shared_until?->isFuture() === true;
    }
}
