<?php

declare(strict_types=1);

namespace App\Modules\Sharing;

use App\Modules\Sharing\Contracts\ShareTrail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class Trail implements ShareTrail
{
    public const COOKIE = 'sre_share';

    public const VISITOR = 'sre_visitor';

    public const DAYS = 90;

    public function of(Request $request): ?array
    {
        $token = $request->cookie(self::COOKIE);
        $link = is_string($token) ? DB::table('share_links')->where('token', $token)->first(['id', 'user_id']) : null;

        // Nobody earns from their own visit.
        return $link === null || $link->user_id === $request->user()?->getAuthIdentifier() ? null : ['link' => (int) $link->id, 'user' => (int) $link->user_id];
    }
}
