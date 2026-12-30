<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Admin: what the lender said. Until the lender is connected, a person at SRE types it here. */
final class SettlementController
{
    public function yes(#[CurrentUser] User $user, Request $request, Settlement $settlement, int $id): RedirectResponse
    {
        $reference = $request->validate(['reference' => ['required', 'string', 'min:2', 'max:80']], ['reference.required' => 'Type the number of the lender for this payment.'])['reference'];
        $settlement->yes(SettlementAsk::query()->findOrFail($id), $reference, $user);

        return back()->with('message', 'Paid by the lender. It goes on like any paid invoice.');
    }

    public function no(#[CurrentUser] User $user, Request $request, Settlement $settlement, int $id): RedirectResponse
    {
        $settlement->no(SettlementAsk::query()->findOrFail($id), $request->validate(['reason' => ['required', 'string', 'min:3', 'max:300']])['reason'], $user);

        return back()->with('message', 'They hear it now, and can pay by card.');
    }

    public function sent(#[CurrentUser] User $user, Settlement $settlement, int $id): RedirectResponse
    {
        $settlement->sent(Refund::query()->with('bill')->findOrFail($id), $user);

        return back()->with('message', 'Written down. The person sees that it was sent.');
    }
}
