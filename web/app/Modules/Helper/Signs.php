<?php

declare(strict_types=1);

namespace App\Modules\Helper;

use App\Models\User;
use App\Platform\Helper\Help;
use App\Platform\Helper\Sign;
use App\Platform\Roles\RoleContext;
use App\Platform\Settings\Settings;
use Illuminate\Support\Facades\DB;

/** The signs of one person, without what they put away. */
final readonly class Signs
{
    public function __construct(private Help $help, private Settings $settings) {}

    /** @return list<Sign> */
    public function of(User $user, RoleContext $role): array
    {
        $hidden = DB::table('helper_signs')->where('user_id', $user->id)->where('hidden_until', '>', now())->pluck('key')->all();

        return array_values(array_filter($this->help->signs($user, $role), fn (Sign $one): bool => ! in_array($one->key, $hidden, true)));
    }

    public function hide(User $user, string $key): void
    {
        DB::table('helper_signs')->upsert([['user_id' => $user->id, 'key' => $key, 'hidden_until' => now()->addDays((int) $this->settings->get('helper.away-days'))]], ['user_id', 'key'], ['hidden_until']);
    }

    /** True only the first time. */
    public function tell(User $user, string $key): bool
    {
        DB::table('helper_signs')->insertOrIgnore(['user_id' => $user->id, 'key' => $key]);

        return DB::table('helper_signs')->where(['user_id' => $user->id, 'key' => $key])->whereNull('told_at')->update(['told_at' => now()]) === 1;
    }
}
