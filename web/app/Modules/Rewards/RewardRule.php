<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $series the first version of this rule
 * @property int $version
 * @property string $name
 * @property string $kind
 * @property string $part
 * @property array<string, mixed> $terms
 * @property string $status
 * @property string|null $note
 * @property CarbonImmutable|null $tried_at
 * @property CarbonImmutable|null $live_at
 * @property CarbonImmutable|null $ended_at
 * @property int|null $made_by
 * @property int|null $approved_by
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class RewardRule extends Model
{
    /** A rule for everything that has no rule of its own: credits, an offer plan, Early Access and what comes later. */
    public const ANY = 'any';

    /** What a rule for everything else divides. A boost goes with its home, a subscription has its own levels, and a referral fee too. */
    public const OTHERS = ['advert', 'credits', 'offers', 'early', 'featured'];

    protected $guarded = [];

    protected $attributes = ['series' => null, 'version' => 1, 'status' => 'draft', 'note' => null, 'tried_at' => null, 'live_at' => null, 'ended_at' => null, 'approved_by' => null];

    protected function casts(): array
    {
        return ['terms' => 'array', ...array_fill_keys(['tried_at', 'live_at', 'ended_at', 'created_at', 'updated_at'], 'immutable_datetime')];
    }

    public function read(): Terms
    {
        return Terms::from($this->terms);
    }

    /**
     * The live rules for what was paid. Its own rule comes first, and then the one for everything else.
     *
     * @return Collection<int, self>
     */
    public static function liveFor(string $kind): Collection
    {
        $own = self::query()->where(['status' => 'live', 'kind' => $kind])->orderBy('id')->get();

        return $own->isEmpty() && in_array($kind, self::OTHERS, true) ? self::query()->where(['status' => 'live', 'kind' => self::ANY])->orderBy('id')->get() : $own;
    }

    /** @return list<string> the kinds of payments that this rule divides */
    public function kinds(): array
    {
        return $this->kind !== self::ANY ? [$this->kind] : array_values(array_diff(self::OTHERS, self::query()->where('status', 'live')->pluck('kind')->all()));
    }

    /** Two rules may not both divide the same money. */
    public function meets(self $other): bool
    {
        return $this->kind === $other->kind && ($this->part === $other->part || $this->part === 'whole' || $other->part === 'whole');
    }
}
