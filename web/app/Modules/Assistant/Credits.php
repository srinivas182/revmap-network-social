<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Reply;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Assistant\Contracts\Writer;
use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Counts AI credits. Free ones are used first, and start again each month. */
final class Credits implements AiDesk
{
    public function __construct(private readonly Writer $writer, private readonly Settings $settings, private readonly Features $features) {}

    public function ask(User $user, ?int $agencyId, Task $task, string $rules, string $facts, int $words, ?Closure $isGood = null, array $pictures = []): Reply
    {
        if (! $this->isOn($user)) {
            return new Reply('off');
        }

        $use = $this->take($user, $agencyId, $task);

        if (is_string($use)) {
            return new Reply($use);
        }

        $answer = $pictures === [] ? $this->writer->write($rules, $facts, $words) : $this->writer->write($rules, $facts, $words, $pictures);

        // A number that is not in the facts is made up. A buyer must never read it. In a workflow "two hours" becomes 2, and the person reads every step first, so there only money counts.
        $madeUp = $answer === null ? [] : ($task === Task::FlowDraft ? Numbers::madeUpMoney($answer['text'], $facts) : Numbers::madeUp($answer['text'], $facts));

        if ($answer === null || $madeUp !== [] || ($isGood !== null && ! $isGood($answer['text']))) {
            $this->giveBack($use);

            return new Reply('failed', left: $this->purse($user, $agencyId)->left());
        }

        DB::table('ai_uses')->where('id', $use)->update(['status' => 'done', 'tokens_in' => $answer['in'], 'tokens_out' => $answer['out']]);

        return new Reply('done', $answer['text'], $this->purse($user, $agencyId)->left());
    }

    public function free(Task $task, string $rules, string $facts, int $words, array $pictures = []): ?string
    {
        if (! $this->writer->isReady() || ! $this->mayHelpFree()) {
            return null;
        }

        $answer = $pictures === [] ? $this->writer->write($rules, $facts, $words) : $this->writer->write($rules, $facts, $words, $pictures);

        if ($answer === null || (in_array($task, [Task::Ask, Task::DeskSummary], true) && Numbers::madeUp($answer['text'], $facts) !== [])) {
            $answer !== null && $this->spend($task, $answer);

            return null;
        }

        $this->spend($task, $answer);

        return $answer['text'];
    }

    /** Counts one more free help of today, inside the limits of the day and the month. */
    public function mayHelpFree(): bool
    {
        $today = now('Australia/Melbourne')->toDateString();
        Cache::add("assistant.free.{$today}", 0, now()->addDays(2));

        return $this->spentCents() < (int) $this->settings->get('assistant.month-limit') * 100 && Cache::increment("assistant.free.{$today}") <= (int) $this->settings->get('assistant.free-daily');
    }

    /** What free help cost this month, in US cents. */
    public function spentCents(): float
    {
        $used = DB::table('ai_free_days')->where('day', '>=', now('Australia/Melbourne')->startOfMonth()->toDateString())->selectRaw('coalesce(sum(tokens_in), 0) as tokens_in, coalesce(sum(tokens_out), 0) as tokens_out')->first();

        return $this->cents((int) ($used->tokens_in ?? 0), (int) ($used->tokens_out ?? 0));
    }

    public function cents(int $in, int $out): float
    {
        return ($in * (int) $this->settings->get('assistant.price-in') + $out * (int) $this->settings->get('assistant.price-out')) / 1_000_000;
    }

    /** @param array{text: string, in: int, out: int} $answer */
    public function spend(Task $task, array $answer): void
    {
        DB::table('ai_free_days')->upsert([['day' => now('Australia/Melbourne')->toDateString(), 'task' => $task->value, 'uses' => 1, 'tokens_in' => $answer['in'], 'tokens_out' => $answer['out']]], ['day', 'task'], ['uses' => DB::raw('ai_free_days.uses + 1'), 'tokens_in' => DB::raw('ai_free_days.tokens_in + excluded.tokens_in'), 'tokens_out' => DB::raw('ai_free_days.tokens_out + excluded.tokens_out')]);
    }

    public function offer(User $user, ?int $agencyId): array
    {
        $on = $this->isOn($user);

        return ['on' => $on, 'left' => $on ? $this->purse($user, $agencyId)->left() : 0, 'costs' => $this->costs()];
    }

    public function isOn(User $user): bool
    {
        return $this->features->enabled('assistant.tools', $user) && $this->writer->isReady();
    }

    /** @return array<string, int> */
    public function costs(): array
    {
        $costs = [];

        foreach (Task::paid() as $task) {
            $costs[$task->value] = (int) $this->settings->get($task->setting());
        }

        return $costs;
    }

    /** Finds the purse, and fills it with this month's free credits when a new month has begun. */
    public function purse(User $user, ?int $agencyId): Purse
    {
        $month = now('Australia/Melbourne')->format('Y-m');
        $free = $this->freeEachMonth($agencyId !== null);
        $purse = Purse::query()->createOrFirst($agencyId === null ? ['user_id' => $user->id] : ['agency_id' => $agencyId], ['month' => $month, 'free' => $free]);

        if ($purse->month !== $month) {
            // Only the first request of the month fills it, even when two arrive together.
            Purse::query()->whereKey($purse->id)->where('month', '<>', $month)->update(['month' => $month, 'free' => $free]);
            $purse->refresh();
        }

        return $purse;
    }

    public function freeEachMonth(bool $agency): int
    {
        return (int) $this->settings->get($agency ? 'assistant.free-agency' : 'assistant.free-person');
    }

    public function used(Purse $purse, ?int $userId = null): int
    {
        return (int) -DB::table('ai_uses')->where('purse_id', $purse->id)->where('task', '<>', 'added')->where('status', '<>', 'returned')->where('created_at', '>=', self::monthStart())
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))->sum(DB::raw('free + extra'));
    }

    public static function monthStart(): CarbonImmutable
    {
        return CarbonImmutable::now('Australia/Melbourne')->startOfMonth()->utc();
    }

    public function add(Purse $purse, int $credits, string $note, ?User $by): void
    {
        DB::transaction(function () use ($purse, $credits, $note, $by): void {
            Purse::query()->whereKey($purse->id)->increment('extra', $credits, ['asked_at' => null]);
            DB::table('ai_uses')->insert(['purse_id' => $purse->id, 'user_id' => $by?->id, 'task' => 'added', 'extra' => $credits, 'status' => 'done', 'note' => $note, 'created_at' => now()]);
        });
    }

    /** Puts credits back when an answer never came, such as after a crash. */
    public function giveBack(int $useId): void
    {
        DB::transaction(function () use ($useId): void {
            $use = DB::table('ai_uses')->where(['id' => $useId, 'status' => 'running'])->lockForUpdate()->first();

            if ($use === null) {
                return;
            }

            DB::table('ai_uses')->where('id', $useId)->update(['status' => 'returned']);
            Purse::query()->whereKey($use->purse_id)->toBase()->incrementEach(['free' => -$use->free, 'extra' => -$use->extra]);
        });
    }

    /** @return int|string the number of the use, or why it was refused */
    private function take(User $user, ?int $agencyId, Task $task): int|string
    {
        $cost = $this->costs()[$task->value];
        $purse = $this->purse($user, $agencyId);

        return DB::transaction(function () use ($user, $purse, $task, $cost): int|string {
            $purse = Purse::query()->lockForUpdate()->findOrFail($purse->id);
            $limit = DB::table('ai_limits')->where(['purse_id' => $purse->id, 'user_id' => $user->id])->value('month_limit');

            if ($purse->left() < $cost) {
                return 'empty';
            }

            if ($limit !== null && $this->used($purse, $user->id) + $cost > (int) $limit) {
                return 'limit';
            }

            $free = min($purse->free, $cost);
            $purse->update(['free' => $purse->free - $free, 'extra' => $purse->extra - ($cost - $free)]);

            return DB::table('ai_uses')->insertGetId(['purse_id' => $purse->id, 'user_id' => $user->id, 'task' => $task->value, 'free' => -$free, 'extra' => -($cost - $free), 'status' => 'running', 'created_at' => now()]);
        });
    }
}
