<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Platform\Settings\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: what the lender said. Until the lender is connected, a person at SRE types it here. */
final class SettlementController
{
    /** The page of the made-up lender on a test server. Nothing is asked and nothing is kept. */
    public function lender(#[CurrentUser] User $user, Request $request, Settings $settings): Response
    {
        abort_unless(str_ends_with((string) $settings->get('billing.lender-link'), '/billing/test-lender'), 404);
        $id = (int) preg_replace('/\D/', '', (string) $request->string('order')->limit(20, ''));
        $ask = SettlementAsk::query()->with('bill.lines')->where(['bill_id' => $id, 'user_id' => $user->id])->latest('id')->firstOrFail();

        return Inertia::render('billing/test-lender', ['name' => $ask->lender, 'bill' => $id, 'words' => $ask->bill->words(), 'total' => $ask->bill->total, 'status' => $ask->status]);
    }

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
