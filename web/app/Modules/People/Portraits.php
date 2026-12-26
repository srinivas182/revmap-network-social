<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\People\Contracts\Faces;
use App\Platform\Roles\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class Portraits implements Faces
{
    /** Who works in public comes first, a plain member last. */
    private const ORDER = [Role::Agency, Role::Agent, Role::PropertyManager, Role::BuyersAgent, Role::Community, Role::Advertiser, Role::Staff, Role::Seller, Role::Socialiser, Role::Buyer];

    public function __construct(private Showcase $showcase, private PictureMaker $pictures) {}

    public function of(array $ids): array
    {
        $roles = $this->roles($ids);
        $photos = AgentProfile::query()->whereKey($ids)->get(['user_id', 'photo'])->keyBy('user_id');
        $public = $this->showcase->agents($ids);
        $found = [];

        foreach (User::query()->whereKey($ids)->get(['id', 'name', 'is_group']) as $user) {
            $role = Role::from($roles[$user->id] ?? Role::Buyer->value);
            $isOpen = $user->is_group || isset($public[$user->id]);
            $words = preg_split('/\s+/', trim($user->name)) ?: [''];
            $found[$user->id] = [
                'name' => $isOpen || count($words) === 1 ? $user->name : $words[0].' '.Str::upper(Str::substr($words[count($words) - 1], 0, 1)).'.',
                'role' => $user->is_group ? Role::Community->value : $role->value, 'label' => $user->is_group ? Role::Community->label() : $role->label(),
                'photo' => $this->showcase->address($photos->get($user->id)?->photo, 's'), 'link' => isset($public[$user->id]) ? "/agent/{$public[$user->id]['slug']}" : null, 'isOpen' => $isOpen,
            ];
        }

        return $found;
    }

    public function keep(int $userId, string $picture): void
    {
        AgentProfile::query()->updateOrCreate(['user_id' => $userId], ['photo' => $this->pictures->make("people/{$userId}", $picture, ProfileController::PHOTO)]);
    }

    public function roles(array $ids): array
    {
        $order = array_flip(array_column(self::ORDER, 'value'));
        $found = [];

        foreach (array_chunk($ids, 1000) as $some) {
            foreach (DB::table('memberships')->whereIn('user_id', $some)->where('status', '<>', 'ended')->get(['user_id', 'role']) as $one) {
                $id = (int) $one->user_id;

                if (isset($order[$one->role]) && (! isset($found[$id]) || $order[$one->role] < $order[$found[$id]])) {
                    $found[$id] = (string) $one->role;
                }
            }
        }

        return $found;
    }
}
