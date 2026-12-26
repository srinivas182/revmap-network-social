<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Models\User;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Features\Features;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Once a month: your statement is ready. Only for people with something in it. */
final class TellStatements extends Command
{
    protected $signature = 'ledger:statements';

    protected $description = 'Tell members that the statement of last month is ready';

    public function handle(Features $features, Notifier $notifier): int
    {
        $month = Period::month(CarbonImmutable::now(Period::ZONE)->startOfMonth()->subMonth());
        $ids = Line::query()->where('account', Account::Ready)->whereNotNull('user_id')->whereHas('posting', fn ($posting) => $posting->where('at', '>=', $month->from)->where('at', '<', $month->to))->distinct()->pluck('user_id');

        foreach (User::query()->whereKey($ids)->whereNull('closes_at')->lazyById(200) as $user) {
            if ($features->enabled('wallet.on', $user)) {
                $statement = Statement::of($user->id, $month);
                $title = "Your statement for {$month->label}";
                $words = 'You had $'.number_format($statement->close / 100, 2).' available at the end of the month.';
                $notifier->tell($user, new Alert(AlertKind::Reward, "statement.{$month->key}", $title, $words, "/wallet/{$month->key}", new Letter($title, $title, $user->firstName(), [$words], button: 'See the statement', link: url("/wallet/{$month->key}"), key: 'money.statement')));
            }
        }

        return self::SUCCESS;
    }
}
