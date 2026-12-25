<?php

declare(strict_types=1);

namespace App\Modules\Offers;

use Illuminate\Database\Eloquent\Model;

/**
 * What SRE allows in one state.
 *
 * @property string $state
 * @property bool $is_open
 * @property bool $may_show_best
 * @property string|null $note
 */
final class State extends Model
{
    public const CREATED_AT = null;

    public $incrementing = false;

    protected $table = 'offer_states';

    protected $primaryKey = 'state';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_open' => 'boolean', 'may_show_best' => 'boolean'];
    }

    /** The state at the end of an address, such as "1 Bay Road, Geelong VIC 3220". */
    public static function ofAddress(string $address): ?self
    {
        return preg_match('/\b([A-Z]{2,3}) \d{4}$/', trim($address), $found) === 1 ? self::query()->find($found[1]) : null;
    }
}
