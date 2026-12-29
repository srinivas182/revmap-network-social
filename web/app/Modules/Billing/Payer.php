<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Platform\Roles\Permission;
use App\Platform\Roles\RoleContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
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
 * @property int|null $monthly_limit cents that may stand open at once; null when they pay for each home at once
 * @property CarbonImmutable|null $monthly_on when the last monthly bill was made
 */
final class Payer extends Model
{
    protected $guarded = [];

    protected $attributes = ['agency_id' => null, 'user_id' => null, 'abn' => null, 'stripe_customer' => null, 'method' => null, 'xero_contact' => null, 'monthly_limit' => null, 'monthly_on' => null];

    protected function casts(): array
    {
        return ['method' => 'array', 'monthly_limit' => 'integer', 'monthly_on' => 'immutable_date'];
    }

    /** @param bool $forAgency for things the whole agency shares, such as AI credits */
    public static function for(User $user, ?RoleContext $role, bool $forAgency = false): self
    {
        // Someone who may not spend the agency's money pays with their own, and the bill is theirs to open.
        $agency = $role === null || (($role->paysOwn || ! $role->can(Permission::Publish)) && ! $forAgency) ? null : $role->agencyId;

        return self::query()->createOrFirst($agency === null ? ['user_id' => $user->id] : ['agency_id' => $agency], ['name' => $agency === null ? $user->name : (string) $role->agencyName, 'email' => $user->email]);
    }

    /**
     * Whose bills this person may open. Their own always, also after the agency starts to pay for them.
     *
     * @return list<int>
     */
    public static function seenBy(User $user, ?RoleContext $role): array
    {
        return array_values(self::query()->where('user_id', $user->id)->when($role?->agencyId !== null && $role->maySpend(), fn (Builder $query) => $query->orWhere('agency_id', $role?->agencyId))->pluck('id')->all());
    }

    /** What is not paid yet, now and later, in cents. */
    public function open(): int
    {
        return (int) Bill::query()->where('payer_id', $this->id)->whereIn('status', Bill::OWED)->sum('total')
            + (int) FeePart::query()->where('status', 'waiting')->whereHas('plan', fn (Builder $plan) => $plan->where('payer_id', $this->id))->sum('amount');
    }
}
