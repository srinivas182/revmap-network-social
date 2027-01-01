<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * What an owner and a guest agree to, in plain words. HQ can change the points, and each change is a new version.
 *
 * @property int $id
 * @property string $reader owner or guest
 * @property int $version
 * @property list<string> $points
 * @property int|null $user_id
 * @property CarbonImmutable $created_at
 */
final class Terms extends Model
{
    public const UPDATED_AT = null;

    /** @var array<string, list<string>> used until HQ writes its own */
    public const FIRST = [
        'owner' => [
            'SRE is a marketing service. We show your home and send people to you. You manage the bookings, the guests, the payments, refunds and complaints.',
            'You pay your own costs: the SRE listing fee, taxes, levies, payment fees and insurance. Where your state has a levy for short stays, you register and pay it.',
            'You have the right to let this home for short stays, and your registration number is correct where your state asks for one.',
            'Your photos, prices, dates and words are true, and you keep them up to date. The price shows every fee that a guest must pay.',
            'The booking is an agreement between you and the guest. SRE is not part of it.',
            'We do not promise a number of visitors or bookings.',
            'When the listing fee is not paid, we hide your home until it is.',
            'We can take a home off the site when something in it is not true, not safe or against the law.',
        ],
        'guest' => [
            'You book and pay with the owner. The agreement is between you and the owner.',
            'The owner answers for the home, the price, the dates, refunds and the bond.',
            'The house rules, the times to arrive and leave, and the cancellation rule of the owner apply to your stay.',
            'SRE shows the home. SRE does not own, check or manage it.',
            'Your rights under Australian consumer law stay the same.',
            'Write an honest review after your stay, and tell SRE when something is wrong.',
        ],
    ];

    protected $table = 'stay_terms';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['points' => 'array', 'created_at' => 'immutable_datetime'];
    }

    /** @return array{version: int, points: list<string>} */
    public static function now(string $reader): array
    {
        $last = self::query()->where('reader', $reader)->orderByDesc('version')->first();

        return ['version' => $last->version ?? 1, 'points' => $last->points ?? self::FIRST[$reader]];
    }
}
