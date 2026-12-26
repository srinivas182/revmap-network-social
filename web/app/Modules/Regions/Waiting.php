<?php

declare(strict_types=1);

namespace App\Modules\Regions;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Someone who waits until we open in a suburb.
 *
 * @property int $id
 * @property string $slug
 * @property string $suburb
 * @property string $state
 * @property string $postcode
 * @property string $what
 * @property string $email
 * @property string $person
 * @property string $token
 * @property CarbonImmutable|null $told_at
 * @property CarbonImmutable $created_at
 */
final class Waiting extends Model
{
    public const WHAT = ['buy' => 'I look for a home', 'sell' => 'I want to sell or rent out', 'agent' => 'I am an agent'];

    /** One address may wait for so many suburbs. */
    public const MOST = 10;

    public $timestamps = false;

    protected $table = 'region_waiting';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['email' => 'encrypted', 'told_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public static function mark(string $email): string
    {
        return hash_hmac('sha256', Str::lower(trim($email)), (string) config('app.key'));
    }

    /** @return Builder<self> */
    public static function in(Region $region): Builder
    {
        return self::query()->whereNull('told_at')->where('state', $region->state)->whereIn('postcode', $region->postcodes);
    }
}
