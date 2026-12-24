<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Modules\Listings\Contracts\HomeCounts;
use Illuminate\Support\Facades\DB;
use stdClass;

final class PostcodeCounts implements HomeCounts
{
    public function byPostcode(): array
    {
        return DB::table('listings')->whereNull('held_at')->whereIn('status', [Status::ComingSoon->value, Status::Active->value, Status::UnderOffer->value])->whereNotNull('postcode')->selectRaw('postcode, count(*) as homes, mode() within group (order by suburb) as suburb')->groupBy('postcode')->get()
            ->mapWithKeys(fn (stdClass $one): array => [(string) $one->postcode => ['suburb' => (string) $one->suburb, 'homes' => (int) $one->homes]])->all();
    }
}
