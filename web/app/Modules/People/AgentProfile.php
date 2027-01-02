<?php

declare(strict_types=1);

namespace App\Modules\People;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $user_id
 * @property array{place: string, path: string, width: int, height: int}|null $photo
 * @property string|null $headline
 * @property string|null $about
 * @property string|null $phone
 * @property bool $is_shown
 * @property array<string, string>|null $links their own pages: website, facebook, instagram, linkedin, youtube, tiktok
 * @property bool $show_costs buyers see “Cost to buy” on the homes of this agent
 * @property string|null $address
 * @property string|null $calendar_link where people book a time, such as Calendly
 * @property list<string>|null $works_in see Contracts\Field; null when nobody asked yet
 * @property array{look: string, closing: string, on: bool}|null $signature
 */
final class AgentProfile extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'user_id';

    protected $guarded = [];

    protected $attributes = ['photo' => null, 'headline' => null, 'about' => null, 'phone' => null, 'is_shown' => true, 'links' => null, 'address' => null, 'calendar_link' => null, 'signature' => null, 'works_in' => null, 'show_costs' => true];

    protected function casts(): array
    {
        return ['photo' => 'array', 'is_shown' => 'boolean', 'links' => 'array', 'signature' => 'array', 'works_in' => 'array', 'show_costs' => 'boolean'];
    }
}
