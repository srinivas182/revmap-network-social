<?php

declare(strict_types=1);

namespace App\Modules\Ledger;

use App\Modules\Ledger\Contracts\Account;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $posting_id
 * @property Account $account
 * @property int|null $user_id
 * @property int $cents
 * @property string|null $words
 * @property-read Posting $posting
 */
final class Line extends Model
{
    public $timestamps = false;

    protected $table = 'ledger_lines';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['account' => Account::class, 'cents' => 'integer'];
    }

    /** @return BelongsTo<Posting, $this> */
    public function posting(): BelongsTo
    {
        return $this->belongsTo(Posting::class);
    }
}
