<?php

declare(strict_types=1);

namespace App\Platform\Features;

use Illuminate\Database\Eloquent\Model;

/**
 * @property string $key
 * @property Audience $audience
 * @property array{roles?: list<string>, agencies?: list<int>, people?: list<int>}|null $chosen
 */
final class FeatureSwitch extends Model
{
    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['key', 'audience', 'chosen'];

    protected function casts(): array
    {
        return ['audience' => Audience::class, 'chosen' => 'array'];
    }
}
