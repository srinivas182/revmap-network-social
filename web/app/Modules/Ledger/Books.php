<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

final class Books implements Ledger
{
    public function stand(string $topic, array $balances, string $code, string $words, ?int $by = null): bool
    {
        if (array_sum(array_map(fn (Balance $one): int => $one->cents, $balances)) !== 0) {
            throw new LogicException("The balances of {$topic} do not add up to zero.");
        }

        return DB::transaction(function () use ($topic, $balances, $code, $words, $by): bool {
            // One posting at a time, so each one can carry the mark of the one before it.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['ledger']);
            $key = fn (string $account, ?int $user): string => "{$account}:{$user}";
            $now = [];

            foreach (DB::table('ledger_lines')->join('ledger_postings', 'ledger_postings.id', '=', 'posting_id')->where('topic', $topic)->selectRaw('account, user_id, sum(cents) as cents')->groupBy('account', 'user_id')->get() as $one) {
                $now[$key($one->account, $one->user_id)] = ['account' => (string) $one->account, 'user_id' => $one->user_id === null ? null : (int) $one->user_id, 'cents' => -(int) $one->cents, 'words' => null];
            }

            foreach ($balances as $one) {
                $at = $key($one->account->value, $one->userId);
                $now[$at] = ['account' => $one->account->value, 'user_id' => $one->userId, 'cents' => ($now[$at]['cents'] ?? 0) + $one->cents, 'words' => $one->words ?? $now[$at]['words'] ?? null];
            }

            $lines = array_values(array_filter($now, fn (array $one): bool => $one['cents'] !== 0));

            if ($lines === []) {
                return false;
            }

            $this->write($topic, $lines, $code, $words, $by);

            return true;
        });
    }

    /** @param list<array{account: string, user_id: int|null, cents: int, words: string|null}> $lines */
    private function write(string $topic, array $lines, string $code, string $words, ?int $by): void
    {
        $before = (string) (Posting::query()->orderByDesc('id')->value('mark') ?? str_repeat('0', 64));
        $posting = ['topic' => $topic, 'code' => $code, 'words' => mb_substr($words, 0, 300), 'by' => $by, 'at' => CarbonImmutable::now()->startOfSecond()];
        $made = Posting::query()->create([...$posting, 'before' => $before, 'mark' => self::mark($before, $posting, $lines)]);
        Line::query()->insert(array_map(fn (array $line): array => ['posting_id' => $made->id, ...$line, 'words' => $line['words'] === null ? null : mb_substr($line['words'], 0, 300)], $lines));
    }

    /**
     * @param  array{topic: string, code: string, words: string, by: int|null, at: CarbonImmutable}  $posting
     * @param  list<array{account: string, user_id: int|null, cents: int, words: string|null}>  $lines
     */
    public static function mark(string $before, array $posting, array $lines): string
    {
        return hash('sha256', (string) json_encode([$before, $posting['topic'], $posting['code'], $posting['words'], $posting['by'], $posting['at']->getTimestamp(), array_map(fn (array $line): array => [$line['account'], $line['user_id'], $line['cents']], $lines)]));
    }

    public function madeOf(int $userId, array $topics): array
    {
        return app(Purposes::class)->of($userId, $topics);
    }

    public function standing(string $topic, Account $account): int
    {
        return (int) DB::table('ledger_lines')->join('ledger_postings', 'ledger_postings.id', '=', 'posting_id')->where(['topic' => $topic, 'account' => $account->value])->sum('cents');
    }

    public function of(int $userId): array
    {
        $sums = DB::table('ledger_lines')->where('user_id', $userId)->selectRaw('account, sum(cents) as cents')->groupBy('account')->pluck('cents', 'account');

        return array_map(fn (string $account): int => (int) ($sums[$account] ?? 0), array_combine($all = array_column(Account::cases(), 'value'), $all));
    }

    public function earned(int $userId): int
    {
        $sums = $this->of($userId);

        return $sums['ready'] + $sums['leaving'] + $sums['paid'] + $sums['withheld'] + $sums['gst'];
    }

    public function recent(int $userId): array
    {
        return array_slice(array_reverse(Statement::of($userId, Period::year())->rows), 0, 40);
    }

    /** @return array{postings: int, problems: list<string>} reads every posting again */
    public function prove(): array
    {
        $problems = [];
        $before = str_repeat('0', 64);
        $count = 0;

        foreach (Posting::query()->with('lines')->lazyById(500) as $one) {
            $count++;
            $lines = array_values($one->lines->map(fn (Line $line): array => ['account' => $line->account->value, 'user_id' => $line->user_id, 'cents' => $line->cents, 'words' => null])->all());

            if (array_sum(array_column($lines, 'cents')) !== 0) {
                $problems[] = "{$one->number()} does not balance.";
            }

            if ($one->before !== $before || $one->mark !== self::mark($before, ['topic' => $one->topic, 'code' => $one->code, 'words' => $one->words, 'by' => $one->by, 'at' => $one->at], $lines)) {
                $problems[] = "{$one->number()} was changed, or one before it is missing.";
            }

            $before = $one->mark;
        }

        return ['postings' => $count, 'problems' => array_slice($problems, 0, 20)];
    }
}
