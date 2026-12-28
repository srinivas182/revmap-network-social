<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Leads\Contracts\HomeBuyers;
use Illuminate\Support\Facades\DB;

final readonly class Buyers implements HomeBuyers
{
    public function __construct(private LeadWork $work) {}

    public function asked(int $listingId): array
    {
        return Lead::query()->where(['kind' => 'home', 'subject_id' => $listingId])->whereNull('cleared_at')->latest('id')->limit(200)->pluck('name', 'id')->all();
    }

    public function keep(int $listingId, array $buyer, ?int $price, User $by): void
    {
        $lead = isset($buyer['lead']) ? Lead::query()->where(['kind' => 'home', 'subject_id' => $listingId])->findOrFail($buyer['lead']) : null;

        DB::table('home_buyers')->updateOrInsert(['listing_id' => $listingId], [
            'lead_id' => $lead?->id, 'name' => $lead->name ?? (string) ($buyer['name'] ?? ''), 'email' => $lead === null ? ($buyer['email'] ?? null) : $lead->email, 'phone' => $lead === null ? ($buyer['phone'] ?? null) : $lead->phone, 'said_by' => $by->id, 'created_at' => now(),
        ]);

        // The lead is won too, so whoever shared the home and brought this buyer is counted.
        $won = $lead === null ? null : Board::stages($lead->board)->firstWhere('kind', 'won');
        $lead === null || $won === null || $this->work->move($lead, $won, $by, $price);
    }

    public function of(int $listingId): ?array
    {
        $one = DB::table('home_buyers')->where('listing_id', $listingId)->first();

        return $one === null ? null : ['name' => (string) $one->name, 'email' => $one->email, 'phone' => $one->phone, 'lead' => $one->lead_id === null ? null : (int) $one->lead_id];
    }
}
