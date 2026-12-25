<?php

declare(strict_types=1);

namespace App\Modules\Rentals;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Someone who knows the applicant. They get one short form by email.
 *
 * @property int $id
 * @property int $application_id
 * @property string $kind home, work or person
 * @property array{name: string, email: string} $who
 * @property string $token
 * @property array<string, string>|null $answers
 * @property CarbonImmutable|null $answered_at
 * @property CarbonImmutable $created_at
 * @property-read Application $application
 */
final class Reference extends Model
{
    public const UPDATED_AT = null;

    /** Plain questions with fixed answers. Never about bonds, disputes, health, family or where someone comes from. */
    public const ASKS = [
        'home' => ['dates' => ['Are these dates right?', ['Yes', 'About right', 'No']], 'rent' => ['Was the rent paid on time?', ['Always', 'Mostly', 'Often late']], 'care' => ['Was the home looked after?', ['Very well', 'Well', 'Not well']], 'again' => ['Would you rent to them again?', ['Yes', 'No']]],
        'work' => ['works' => ['Do they work for you?', ['Yes', 'They did', 'No']], 'pay' => ['Is the income they gave about right?', ['Yes', 'No', 'I may not say']]],
        'person' => ['knows' => ['How long have you known them?', ['Less than a year', '1 to 5 years', 'More than 5 years']], 'trust' => ['Would you trust them with your own home?', ['Yes', 'No']]],
    ];

    protected $table = 'rental_references';

    protected $guarded = [];

    protected $attributes = ['answers' => null, 'answered_at' => null];

    protected function casts(): array
    {
        return ['who' => 'encrypted:array', 'answers' => 'encrypted:array', 'answered_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class, 'application_id');
    }
}
