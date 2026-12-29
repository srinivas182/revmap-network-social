<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $board
 * @property int $stage_id
 * @property string $kind
 * @property int|null $subject_id
 * @property string $about
 * @property int|null $agent_id
 * @property int|null $person_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $message
 * @property list<string> $wants
 * @property string $agreed
 * @property int $score
 * @property list<string> $reasons
 * @property CarbonImmutable|null $answered_at
 * @property CarbonImmutable|null $late_told_at
 * @property CarbonImmutable|null $nudged_at
 * @property CarbonImmutable|null $remind_at
 * @property string|null $remind_of
 * @property CarbonImmutable|null $reminded_at
 * @property int|null $value
 * @property string|null $lost_why
 * @property CarbonImmutable|null $ended_at
 * @property CarbonImmutable $moved_at
 * @property CarbonImmutable|null $cleared_at
 * @property CarbonImmutable $created_at
 * @property string $list ask: somebody asked on SRE; own: a lead that somebody brought
 * @property string|null $type what a lead wants
 * @property-read Stage $stage
 */
final class Lead extends Model
{
    public const TYPES = ['buyer', 'seller', 'tenant', 'investor'];

    protected $guarded = [];

    protected $attributes = ['list' => 'ask', 'type' => null, 'subject_id' => null, 'agent_id' => null, 'person_id' => null, 'email' => null, 'phone' => null, 'message' => null, 'wants' => '[]', 'score' => 0, 'reasons' => '[]', 'answered_at' => null, 'late_told_at' => null, 'nudged_at' => null, 'remind_at' => null, 'remind_of' => null, 'reminded_at' => null, 'value' => null, 'lost_why' => null, 'ended_at' => null, 'cleared_at' => null];

    protected function casts(): array
    {
        $times = ['answered_at', 'late_told_at', 'nudged_at', 'remind_at', 'reminded_at', 'ended_at', 'moved_at', 'cleared_at', 'created_at'];

        return ['wants' => 'array', 'reasons' => 'array', 'score' => 'integer', 'value' => 'integer', ...array_fill_keys($times, 'immutable_datetime')];
    }

    /** @return BelongsTo<Stage, $this> */
    public function stage(): BelongsTo
    {
        return $this->belongsTo(Stage::class);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function unanswered(Builder $query): void
    {
        $query->whereNull('answered_at')->whereNull('ended_at');
    }

    public function note(string $kind, ?string $words, ?int $by): void
    {
        DB::table('lead_events')->insert(['lead_id' => $this->id, 'user_id' => $by, 'kind' => $kind, 'words' => $words, 'created_at' => now()]);
    }

    /** Someone called or wrote back. The first time counts. */
    public function answered(): void
    {
        $this->answered_at === null && $this->update(['answered_at' => now()]);
    }

    /** @return Collection<int, Stage> the stages of the list it is in */
    public function stages(): Collection
    {
        return Board::stages($this->board, $this->list);
    }

    /** What it is called, and where its page is. */
    public function word(): string
    {
        return $this->list === 'own' ? 'lead' : 'enquiry';
    }

    public function link(): string
    {
        return ($this->list === 'own' ? '/leads/' : '/enquiries/').$this->id;
    }

    public function heat(): string
    {
        return $this->score >= 60 ? 'hot' : ($this->score >= 35 ? 'warm' : 'new');
    }
}
