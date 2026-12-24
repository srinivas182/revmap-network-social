<?php

declare(strict_types=1);

namespace App\Modules\People;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $abn
 * @property int $owner_id
 */
final class Agency extends Model
{
    protected $guarded = [];

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }
}
