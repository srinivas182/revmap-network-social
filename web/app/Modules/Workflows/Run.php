<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One time that a workflow ran, and what it did.
 *
 * @property int $id
 * @property int $workflow_id
 * @property string $source
 * @property int|null $about_id
 * @property array{title: string, link: string, key?: string, kind?: string} $facts
 * @property int $at_step
 * @property string $status ready, waiting, done, stopped or failed
 * @property CarbonImmutable|null $due_at
 * @property list<array{at: string, words: string, ok: bool}> $log
 * @property int $done how many things it did
 * @property int $saved minutes of work, about
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable|null $finished_at
 * @property-read Workflow $workflow
 */
final class Run extends Model
{
    public $timestamps = false;

    protected $table = 'workflow_runs';

    protected $guarded = [];

    protected $attributes = ['about_id' => null, 'at_step' => 0, 'status' => 'ready', 'due_at' => null, 'log' => '[]', 'done' => 0, 'saved' => 0, 'finished_at' => null];

    protected function casts(): array
    {
        return ['facts' => 'array', 'log' => 'array', 'due_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Workflow, $this> */
    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }

    public function note(string $words, bool $ok = true): void
    {
        $this->log = [...$this->log, ['at' => now()->toIso8601String(), 'words' => $words, 'ok' => $ok]];
    }
}
