<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use App\Models\User;
use App\Modules\Leads\Contracts\HomeBuyers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final readonly class Buyers implements HomeBuyers
{
    public function __construct(private LeadWork $work) {}

    public function asked(int $listingId): array
    {
        return Lead::query()->where(['kind' => 'home', 'subject_id' => $listingId])->whereNull('cleared_at')->latest('id')->limit(200)->pluck('name', 'id')->all();
    }

    public function keep(int $listingId, array $buyer, ?int $price, User $by): void
    {
        $lead = isset($buyer['lead']) ? Lead::query()->where(['kind' => 'home', 'subject_id' => $listingId])->findOrFail($buyer['lead']) : $this->known($listingId, $buyer);

        DB::table('home_buyers')->updateOrInsert(['listing_id' => $listingId], [
            'lead_id' => $lead?->id, 'name' => $lead->name ?? (string) ($buyer['name'] ?? ''), 'email' => $lead === null ? ($buyer['email'] ?? null) : $lead->email, 'phone' => $lead === null ? ($buyer['phone'] ?? null) : $lead->phone, 'said_by' => $by->id, 'created_at' => now(),
        ]);

        // The lead is won too, so whoever shared the home and brought this buyer is counted.
        $won = $lead === null ? null : $lead->stages()->firstWhere('kind', 'won');
        $lead === null || $won === null || $this->work->move($lead, $won, $by, $price);
    }

    /**
     * The agent chose "Someone else" and typed a person who asked about this home. That lead is won too.
     *
     * @param  array<string, mixed>  $buyer
     */
    private function known(int $listingId, array $buyer): ?Lead
    {
        $email = Str::lower(trim((string) ($buyer['email'] ?? '')));
        $phone = substr((string) preg_replace('/\D/', '', (string) ($buyer['phone'] ?? '')), -9);
        $name = Str::lower(Str::squish((string) ($buyer['name'] ?? '')));
        $asked = Lead::query()->where(['kind' => 'home', 'subject_id' => $listingId])->whereNull('cleared_at')->latest('id')->limit(500)->get();
        $same = $asked->first(fn (Lead $one): bool => ($email !== '' && Str::lower((string) $one->email) === $email) || (strlen($phone) === 9 && str_ends_with((string) preg_replace('/\D/', '', (string) $one->phone), $phone)));

        if ($same !== null) {
            return $same;
        }

        // A name alone counts only when it is a whole one, and nobody else asked with it.
        $named = $asked->filter(fn (Lead $one): bool => str_contains($name, ' ') && Str::lower(Str::squish($one->name)) === $name);

        return $named->count() === 1 ? $named->first() : null;
    }

    public function of(int $listingId): ?array
    {
        $one = DB::table('home_buyers')->where('listing_id', $listingId)->first();

        return $one === null ? null : ['name' => (string) $one->name, 'email' => $one->email, 'phone' => $one->phone, 'lead' => $one->lead_id === null ? null : (int) $one->lead_id];
    }
}
