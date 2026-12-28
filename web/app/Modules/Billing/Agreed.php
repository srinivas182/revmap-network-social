<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\Invoices;
use App\Modules\Billing\Contracts\Till;
use Illuminate\Support\Facades\DB;

final readonly class Agreed implements Invoices
{
    public function __construct(private Till $till, private Book $book, private Post $post) {}

    public function raise(User $user, ?int $agencyId, string $agencyName, string $words, int $cents, int $subjectId, int $days): ?int
    {
        if (! $this->till->isOpen() || $cents < 50) {
            return null;
        }

        return DB::transaction(function () use ($user, $agencyId, $agencyName, $words, $cents, $subjectId, $days): int {
            $payer = Payer::query()->createOrFirst($agencyId === null ? ['user_id' => $user->id] : ['agency_id' => $agencyId], ['name' => $agencyId === null ? $user->name : $agencyName, 'email' => $user->email]);
            $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $user->id, 'agency_id' => $agencyId, 'kind' => Kind::Referral, 'status' => 'open', 'total' => $cents, 'gst' => $this->book->gst($cents), 'due_on' => Product::today()->addDays($days)]);
            $bill->lines()->create(['subject_id' => $subjectId, 'words' => mb_substr($words, 0, 250), 'amount' => $cents]);
            $this->book->issue($bill->load(['payer', 'lines']));
            $this->post->ask($bill);

            return $bill->id;
        });
    }

    public function cancel(int $billId): bool
    {
        return DB::transaction(function () use ($billId): bool {
            $bill = Bill::query()->lockForUpdate()->find($billId);

            // While someone has the page to pay open, the money may be on its way.
            if ($bill === null || ! in_array($bill->status, ['open', 'late'], true) || ($bill->session !== null && $bill->updated_at->gt(now()->subMinutes(35)))) {
                return false;
            }

            return $bill->update(['status' => 'cancelled', 'try_at' => null]);
        });
    }
}
