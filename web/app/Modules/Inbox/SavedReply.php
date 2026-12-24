<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int|null $user_id
 * @property int|null $agency_id
 * @property string $title
 * @property string $words
 * @property int $used
 */
final class SavedReply extends Model
{
    protected $guarded = [];
}
