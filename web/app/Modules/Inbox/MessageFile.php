<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $message_id
 * @property string $path
 * @property string $name
 * @property string $mime
 * @property int $size
 * @property-read Message $message
 */
final class MessageFile extends Model
{
    public $timestamps = false;

    protected $table = 'thread_files';

    protected $guarded = [];

    /** @return BelongsTo<Message, $this> */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
