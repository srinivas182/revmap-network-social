<?php

declare(strict_types=1);

namespace App\Modules\Billing;

use App\Models\User;
use App\Modules\Billing\Contracts\Dues;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class MemberDues implements Dues
{
    public function __construct(private Checkout $checkout, private Book $book) {}

    public function page(User $user, ?int $agencyId, string $name, string $words, int $cents, int $subjectId, string $back, string $kind = 'member'): string
    {
        if (! $this->checkout->isOpen($user)) {
            throw ValidationException::withMessages(['order' => 'Paying online is not open yet.']);
        }

        // Outside the writing of the new bill, so a payment that Stripe knows of is kept.
        $sort = Kind::from($kind);
        $this->checkout->clear($sort, [$subjectId]);
        $bill = DB::transaction(function () use ($user, $agencyId, $name, $words, $cents, $subjectId, $sort): Bill {
            $payer = Payer::query()->createOrFirst($agencyId === null ? ['user_id' => $user->id] : ['agency_id' => $agencyId], ['name' => $name, 'email' => $user->email]);

            return $this->write($payer, $user->id, $agencyId, $words, $cents, $subjectId, $sort);
        });

        return $this->checkout->pay($bill, $back, true);
    }

    public function again(string $words, int $cents, int $subjectId, string $kind = 'member', ?int $cardOf = null): bool
    {
        $sort = Kind::from($kind);
        $old = Bill::query()->with('payer')->where(['kind' => $sort->value, 'status' => 'paid'])->whereHas('lines', fn ($line) => $line->where('subject_id', $cardOf ?? $subjectId))->latest('id')->first();

        if ($old === null || ($old->payer->method['type'] ?? null) !== 'card' || ! $this->checkout->isOpen() || $cents < 50) {
            return false;
        }

        $bill = DB::transaction(fn (): Bill => $this->write($old->payer, $old->user_id, $old->agency_id, $words, $cents, $subjectId, $sort));
        ChargeAgain::dispatch($bill->id)->afterCommit();

        return true;
    }

    private function write(Payer $payer, ?int $userId, ?int $agencyId, string $words, int $cents, int $subjectId, Kind $kind): Bill
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ["billing.{$kind->value}.{$subjectId}"]);
        // One that was left open is closed first, so nobody pays the same month twice.
        $this->checkout->clear($kind, [$subjectId]);
        $bill = Bill::query()->create(['payer_id' => $payer->id, 'user_id' => $userId, 'agency_id' => $agencyId, 'kind' => $kind, 'total' => $cents, 'gst' => $this->book->gst($cents)]);
        $bill->lines()->create(['subject_id' => $subjectId, 'words' => mb_substr($words, 0, 250), 'amount' => $cents, 'full_amount' => $cents]);

        return $bill->load(['lines', 'payer']);
    }
}
