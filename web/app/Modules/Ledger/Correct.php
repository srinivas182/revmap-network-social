<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Models\User;
use App\Modules\Ledger\Contracts\Account;
use App\Modules\Ledger\Contracts\Balance;
use App\Modules\Ledger\Contracts\Ledger;
use App\Platform\Audit\Audit;
use App\Platform\Work\SensitiveChange;

/** Gives a member money or takes it back by hand, as a new entry with a reason. A second person agrees. */
final class Correct implements SensitiveChange
{
    public function __construct(private readonly Ledger $ledger, private readonly Audit $audit) {}

    public function apply(array $data, User $asker): string
    {
        $user = User::query()->whereKey((int) $data['user'])->first();
        $cents = (int) $data['cents'];
        abort_if($user === null || $cents === 0, 409, 'This member is not here any more.');
        $id = (string) $data['id'];
        // The same request can never count twice: it says how things stand for its own number.
        $this->ledger->stand("correction:{$id}", [new Balance(Account::Ready, $cents, $user->id, (string) $data['reason']), new Balance(Account::Sre, -$cents)], 'correction', (string) $data['reason'], $asker->id);
        $this->audit->record('ledger.corrected', "user:{$user->id}", after: ['money' => $cents / 100], reason: (string) $data['reason']);

        return ($cents > 0 ? 'Added to' : 'Taken from')." the wallet of {$user->name}.";
    }
}
