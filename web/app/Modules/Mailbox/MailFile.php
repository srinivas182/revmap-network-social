<?php

declare(strict_types=1);

namespace App\Modules\Mailbox;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $mail_id
 * @property string $path
 * @property string $name
 * @property string $mime
 * @property int $size
 */
final class MailFile extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['size' => 'integer'];
    }
}
