<?php

declare(strict_types=1);

namespace App\Modules\Payouts;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who a member is for the tax office, and where their money goes.
 *
 * @property int $id
 * @property int $user_id
 * @property string $kind
 * @property string $name
 * @property array{street: string, suburb: string, state: string, postcode: string} $address
 * @property string|null $abn
 * @property string|null $abn_name
 * @property bool $gst
 * @property string|null $statement
 * @property string $signed_words
 * @property string $signed_by
 * @property string|null $signed_drawing the lines of a signature by hand
 * @property CarbonImmutable $signed_at
 * @property array{name: string, bsb: string, number: string} $bank
 * @property string $bank_end
 * @property string $bank_mark
 * @property CarbonImmutable $bank_at
 * @property string $status
 * @property string $way
 * @property string|null $stripe_id
 * @property CarbonImmutable|null $stripe_at
 * @property string|null $stripe_note
 * @property list<string>|null $doubts
 * @property string|null $reason
 * @property int|null $decided_by
 * @property CarbonImmutable|null $decided_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 */
final class Profile extends Model
{
    public const KINDS = ['person' => 'Me, as a person', 'company' => 'My company', 'trust' => 'My trust', 'charity' => 'A charity or community group'];

    protected $table = 'tax_profiles';

    protected $guarded = [];

    protected $hidden = ['bank', 'address'];

    protected function casts(): array
    {
        return ['address' => 'encrypted:array', 'bank' => 'encrypted:array', 'signed_drawing' => 'encrypted', 'gst' => 'boolean', 'doubts' => 'array', 'signed_at' => 'immutable_datetime', 'stripe_at' => 'immutable_datetime', 'bank_at' => 'immutable_datetime', 'decided_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Two members with one bank account have the same mark. The number itself stays encrypted. */
    public static function mark(string $bsb, string $number): string
    {
        return hash_hmac('sha256', "{$bsb}:{$number}", (string) config('app.key'));
    }
}
