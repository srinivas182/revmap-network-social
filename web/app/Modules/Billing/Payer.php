<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Platform\Roles\RoleContext;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $agency_id
 * @property int|null $user_id
 * @property string $name
 * @property string $email
 * @property string|null $abn
 * @property string|null $stripe_customer
 * @property array{id: string, type: string, label: string, mandate: string|null}|null $method
 * @property string|null $xero_contact
 */
final class Payer extends Model
{
    protected $guarded = [];

    protected $attributes = ['agency_id' => null, 'user_id' => null, 'abn' => null, 'stripe_customer' => null, 'method' => null, 'xero_contact' => null];

    protected function casts(): array
    {
        return ['method' => 'array'];
    }

    public static function for(User $user, ?RoleContext $role): self
    {
        $agency = $role?->agencyId;

        return self::query()->createOrFirst($agency === null ? ['user_id' => $user->id] : ['agency_id' => $agency], ['name' => $agency === null ? $user->name : (string) $role->agencyName, 'email' => $user->email]);
    }
}
