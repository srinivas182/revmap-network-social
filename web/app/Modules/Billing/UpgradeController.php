<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\Till;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Platform\Events\EventRecorder;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** One page: what the home has now, what it gets, and the difference to pay. */
final readonly class UpgradeController
{
    public function __construct(private Upgrades $upgrades, private CurrentRole $current) {}

    public function show(#[CurrentUser] User $user, PublicHomes $homes, Till $till, int $id): Response|HttpResponse
    {
        $role = $this->current->get();
        abort_unless($this->upgrades->mayBuy($user, $role, $id), 404);
        $offer = $this->upgrades->of($id, $role);

        if ($offer === null) {
            return redirect($this->back($id))->with('message', 'This home has no Basic package now, so there is nothing to upgrade.');
        }

        $home = $homes->find($id) ?? abort(404);

        return Inertia::render('billing/upgrade', [
            'home' => ['id' => $id, 'address' => $offer['order']->words, 'photo' => $home->card['photos'][0] ?? null, 'price' => $home->card['price']],
            'name' => $offer['name'], 'full' => $offer['full'], 'paid' => $offer['paid'], 'pay' => $offer['pay'], 'open' => $till->isOpen($user), 'back' => $this->back($id),
        ]);
    }

    public function store(#[CurrentUser] User $user, Request $request, Till $till, EventRecorder $events, int $id): HttpResponse
    {
        $role = $this->current->get();
        abort_unless($this->upgrades->mayBuy($user, $role, $id), 404);
        $offer = $this->upgrades->of($id, $role) ?? throw ValidationException::withMessages(['order' => 'This home has a normal package already.']);

        // The price can change while the page is open. Nobody pays another sum than the one they read.
        if ($request->integer('pay') !== $offer['pay']) {
            throw ValidationException::withMessages(['order' => 'The price changed just now. Please look at it again.']);
        }

        $to = $till->buy($user, $role, [$offer['order']], "/publish/{$id}/upgrade");
        $bill = Bill::query()->where('user_id', $user->id)->where('status', 'paid')->where('updated_at', '>=', now()->subMinute())->whereHas('lines', fn ($line) => $line->where('subject_id', $id))->latest('id')->first();

        // Nothing to pay, so no bank in between.
        if ($offer['pay'] === 0 && $bill !== null) {
            $events->now(Paid::name(), 'bill', $bill->id);
            $to = url($this->back($id));
        }

        return Inertia::location($to);
    }

    private function back(int $id): string
    {
        return $this->current->get()?->role === Role::Seller ? '/sell' : "/listings/{$id}";
    }
}
