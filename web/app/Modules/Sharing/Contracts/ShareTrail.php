<?php

declare(strict_types=1);

namespace App\Modules\Sharing\Contracts;

use Illuminate\Http\Request;

/** Who brought this visitor. Leads, sales and rewards ask here, so everyone gives credit the same way. */
interface ShareTrail
{
    /** @return array{link: int, user: int}|null */
    public function of(Request $request): ?array;
}
