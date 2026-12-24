<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $connection_id
 * @property string $kind
 * @property string $key
 * @property string $asked
 * @property string|null $answer
 * @property int|null $answered_by
 * @property CarbonImmutable|null $answered_at
 */
final class Question extends Model
{
    public const STATUSES = ['active' => 'For sale or rent now', 'under_offer' => 'Under offer', 'sold' => 'Sold', 'let' => 'Let', 'withdrawn' => 'Withdrawn', 'off_market' => 'Off market'];

    protected $table = 'feed_questions';

    protected $guarded = [];

    protected $attributes = ['answer' => null, 'answered_by' => null, 'answered_at' => null];

    protected function casts(): array
    {
        return ['answered_at' => 'immutable_datetime'];
    }

    /** What the listing itself shows until someone answers. */
    public static function note(string $kind, string $asked): ?string
    {
        return match ($kind) {
            'type' => "What type of property is \"{$asked}\"? We show it as Other.",
            'status' => "Your CRM sent the status \"{$asked}\", which we do not know.",
            default => null,
        };
    }

    public function words(): string
    {
        return match ($this->kind) {
            'type' => "What type of property is \"{$this->asked}\"?", 'status' => "Your CRM says \"{$this->asked}\". What does it mean?", default => "Who is {$this->asked}?",
        };
    }
}
