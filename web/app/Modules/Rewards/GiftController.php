<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Modules\Listings\Contracts\OpenTimes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The seller chooses the community group. The link in the message is the key, so nobody needs an account. */
final class GiftController
{
    public function __construct(private readonly Gifts $gifts) {}

    public function show(OpenTimes $homes, string $token): Response
    {
        $ask = GiftAsk::query()->where('token', $token)->firstOrFail();
        $groups = $this->gifts->groups($ask->listing_id);

        return Inertia::render('rewards/gift', [
            'token' => $token, 'home' => $homes->home($ask->listing_id)?->fullAddress, 'money' => $ask->given_at === null ? $this->gifts->money($ask->listing_id) : null, 'groups' => $groups,
            'chosen' => $ask->account_id, 'chosenName' => $ask->account_id === null ? null : (array_column($groups, 'name', 'account')[$ask->account_id] ?? null), 'wish' => $ask->wish, 'name' => $ask->name, 'isGiven' => $ask->given_at !== null,
        ])->withViewData(['seo' => ['title' => 'Choose a community group', 'description' => 'A gift from your sale.', 'url' => url('/'), 'picture' => url('/share-picture.jpg'), 'list' => false, 'data' => []]]);
    }

    public function choose(Request $request, string $token): RedirectResponse
    {
        $input = $request->validate(['group' => ['nullable', 'integer', 'required_without:wish'], 'wish' => ['nullable', 'string', 'min:3', 'max:200', 'required_without:group'], 'name' => ['nullable', 'string', 'max:80']], ['group.required_without' => 'Choose a group, or write the name of another one.', 'wish.*' => 'Write the name of the group, and its town.']);
        $ask = GiftAsk::query()->where('token', $token)->whereNull('given_at')->firstOrFail();
        $group = isset($input['group']) ? (int) $input['group'] : null;
        abort_if($group !== null && ! in_array($group, array_column($this->gifts->groups($ask->listing_id), 'account'), true), 404);
        $ask->update(['account_id' => $group, 'wish' => $group === null ? trim((string) $input['wish']) : null, 'chosen_at' => $group === null ? null : now(), 'name' => filled($input['name'] ?? null) ? trim((string) $input['name']) : null, 'by_phone' => false]);

        return redirect("/gift/{$token}");
    }
}
