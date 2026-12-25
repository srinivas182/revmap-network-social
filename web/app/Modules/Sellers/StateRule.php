<?php

declare(strict_types=1);

namespace App\Modules\Sellers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * What an owner must do in one state to sell without an agent.
 *
 * @property string $state
 * @property bool $is_open
 * @property list<string> $before
 * @property list<string> $later
 * @property string|null $link
 * @property string|null $lawyer
 * @property CarbonImmutable|null $lawyer_on
 * @property int $version
 */
final class StateRule extends Model
{
    public const CREATED_AT = null;

    public $incrementing = false;

    protected $table = 'seller_states';

    protected $primaryKey = 'state';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_open' => 'boolean', 'before' => 'array', 'later' => 'array', 'lawyer_on' => 'immutable_date', 'version' => 'integer'];
    }
}
