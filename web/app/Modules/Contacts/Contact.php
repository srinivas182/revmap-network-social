<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int|null $user_id
 * @property int|null $agency_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $phone_key
 * @property string|null $company
 * @property string $kind
 * @property bool $is_star
 * @property string $source
 * @property CarbonImmutable|null $until
 * @property CarbonImmutable $created_at
 */
final class Contact extends Model
{
    public const KINDS = ['buyer' => 'Buyer', 'seller' => 'Seller', 'renter' => 'Renter', 'landlord' => 'Landlord', 'agent' => 'Agent', 'trade' => 'Tradesperson', 'community' => 'Community', 'friend' => 'Friend or family', 'other' => 'Other'];

    protected $guarded = [];

    protected $attributes = ['email' => null, 'phone' => null, 'phone_key' => null, 'company' => null, 'kind' => 'other', 'is_star' => false, 'source' => 'hand', 'until' => null];

    protected function casts(): array
    {
        return ['is_star' => 'boolean', 'until' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public static function key(?string $phone): ?string
    {
        $digits = (string) preg_replace('/\D/', '', (string) $phone);

        return strlen($digits) >= 6 ? substr($digits, -9) : null;
    }

    public static function mail(?string $email): ?string
    {
        $email = Str::lower(trim((string) $email));

        return $email !== '' && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    public function note(string $words, int $by): void
    {
        DB::table('contact_notes')->insert(['contact_id' => $this->id, 'user_id' => $by, 'words' => mb_substr($words, 0, 2000), 'created_at' => now()]);
        // Someone they still work with stays longer.
        $this->until === null || $this->update(['until' => now()->addMonths(Book::MONTHS)]);
    }
}
