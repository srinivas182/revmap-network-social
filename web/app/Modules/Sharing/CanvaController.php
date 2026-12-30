<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Models\User;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Listings\Contracts\PublicHomes;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Canva makes the design in its own window, with the account of the agent there. From here come the photos, the words and the link. We never see that account. */
final readonly class CanvaController
{
    public const ROLES = [Role::Agent, Role::Agency, Role::Staff, Role::PropertyManager];

    public function __construct(private OpenTimes $homes, private PublicHomes $public, private CurrentRole $current, private Links $links, private Today $today) {}

    public function __invoke(#[CurrentUser] User $user, Request $request): Response
    {
        $role = $this->current->get();
        // The ones for rent too, and the ones that come from a CRM.
        $names = $this->homes->sales($user, $role) + $this->homes->homes($user, $role);
        $id = $request->integer('home');
        $home = isset($names[$id]) ? $this->public->find($id) : null;

        if ($home === null) {
            return Inertia::render('sharing/canva', ['homes' => $names, 'home' => null]);
        }

        $made = $this->links->make($user, "/property/{$home->card['slug']}", (string) $home->card['address'], null, remember: false);
        [$post] = $this->today->post($home, null, $made['ad'] !== null);

        return Inertia::render('sharing/canva', ['homes' => $names, 'home' => ['id' => $id, 'address' => $names[$id], 'photos' => array_slice($post->photos, 0, 12), 'link' => $made['link'], 'words' => implode("\n", array_filter([$made['ad'], $post->title, $post->about, implode(', ', $post->lines), $made['link']]))]]);
    }
}
