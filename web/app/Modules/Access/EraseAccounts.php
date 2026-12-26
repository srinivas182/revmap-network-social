<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Audit\Audit;
use App\Platform\Events\EventRecorder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class EraseAccounts extends Command
{
    protected $signature = 'accounts:erase';

    protected $description = 'Remove the details of people who closed their account two weeks ago';

    public function handle(Memberships $memberships, EventRecorder $events, Audit $audit, SecondProofs $proofs): int
    {
        foreach (User::query()->where('closes_at', '<=', now())->orderBy('id')->limit(500)->get() as $user) {
            rescue(fn () => DB::transaction(function () use ($user, $memberships, $events, $audit, $proofs): void {
                $memberships->endAll($user);
                $user->passkeys()->delete();
                $proofs->dropApp($user);
                $proofs->dropCodes($user);
                OtherAccount::query()->where('user_id', $user->id)->delete();
                Device::query()->where('user_id', $user->id)->delete();
                // Bills and sales keep their number, as the tax rules ask. The person behind it is gone.
                $user->forceFill(['name' => 'Someone who left', 'email' => "closed-{$user->id}@closed.invalid", 'phone' => null, 'phone_verified_at' => null, 'email_verified_at' => null, 'password' => null, 'remember_token' => null, 'share_code' => null, 'last_role' => null, 'suspended_at' => now(), 'closes_at' => null])->save();
                $events->record(new AccountErased($user->id));
                $audit->record('account.erased', 'user:'.$user->id);
            }));
        }

        return self::SUCCESS;
    }
}
