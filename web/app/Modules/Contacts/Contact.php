<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int|null $agency_id
 * @property int|null $user_id
 * @property int|null $agent_id
 * @property string|null $external_id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $phone_key
 * @property string|null $company
 * @property string|null $address
 * @property string|null $suburb
 * @property string|null $state
 * @property string|null $postcode
 * @property list<string> $tags
 * @property string|null $birthday
 * @property CarbonImmutable|null $bought_on
 * @property CarbonImmutable|null $sold_on
 * @property CarbonImmutable|null $appraised_on
 * @property CarbonImmutable|null $last_on
 * @property CarbonImmutable|null $lease_from
 * @property CarbonImmutable|null $lease_until
 * @property array{suburbs?: list<string>, most?: int|null, beds?: int|null}|null $wish
 * @property int|null $listing_id
 * @property string $agree
 * @property string $source
 * @property CarbonImmutable|null $until
 * @property CarbonImmutable $created_at
 */
final class Contact extends Model
{
    public const TAGS = ['Buyer', 'Past buyer', 'Seller', 'Past seller', 'Owner', 'Landlord', 'Renter', 'Investor', 'Tradesperson'];

    public const AGREE = ['yes' => 'Said yes to emails', 'client' => 'Is or was our client', 'ask' => 'Not known, so no campaigns', 'no' => 'Said no'];

    protected $guarded = [];

    protected $attributes = ['tags' => '[]', 'agree' => 'ask', 'source' => 'hand', 'email' => null, 'phone' => null, 'phone_key' => null, 'company' => null, 'address' => null, 'suburb' => null, 'state' => null, 'postcode' => null, 'birthday' => null, 'bought_on' => null, 'sold_on' => null, 'appraised_on' => null, 'last_on' => null, 'lease_from' => null, 'lease_until' => null, 'wish' => null, 'listing_id' => null, 'until' => null, 'external_id' => null, 'agent_id' => null, 'agency_id' => null, 'user_id' => null];

    protected function casts(): array
    {
        return ['tags' => 'array', 'wish' => 'array', ...array_fill_keys(['bought_on', 'sold_on', 'appraised_on', 'last_on', 'lease_from', 'lease_until'], 'immutable_date'), 'until' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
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

    public function firstName(): string
    {
        return Str::before(trim($this->name), ' ');
    }

    public function note(string $words, int $by): void
    {
        DB::table('contact_notes')->insert(['contact_id' => $this->id, 'user_id' => $by, 'words' => mb_substr($words, 0, 2000), 'created_at' => now()]);
        // Someone they still work with stays longer.
        $this->update(['last_on' => today()->toDateString(), ...($this->until === null ? [] : ['until' => now()->addMonths(Book::MONTHS)])]);
    }
}
