<?php

declare(strict_types=1);

namespace App\Modules\People;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $agency_id
 * @property array{place: string, path: string, width: int, height: int}|null $logo
 * @property string|null $colour
 * @property string|null $about
 * @property string|null $phone
 * @property string|null $website
 * @property string|null $email
 * @property string|null $contact the person whom SRE and customers ask for
 * @property string|null $address
 */
final class AgencyProfile extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'agency_id';

    protected $guarded = [];

    protected $attributes = ['logo' => null, 'colour' => null, 'about' => null, 'phone' => null, 'website' => null, 'address' => null, 'email' => null, 'contact' => null];

    protected function casts(): array
    {
        return ['logo' => 'array'];
    }
}
