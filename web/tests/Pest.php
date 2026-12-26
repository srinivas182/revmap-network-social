<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Messages\LetterMail;
use App\Modules\Rewards\RewardRule;
use App\Modules\Rewards\Terms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)
    ->beforeEach(function (): void {
        $this->withoutVite();
        Http::preventStrayRequests();
        Redis::flushdb();
    })
    ->in('Feature', '../app/Modules');

function staff(): User
{
    return User::factory()->staff()->create();
}

function lastCode(string $to): string
{
    return (string) Mail::queued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($to))->last()?->letter->code;
}

/** A reward rule that runs, so sharing can bring money. */
function payingRule(string $who = 'sharer'): void
{
    RewardRule::query()->create(['name' => 'Try', 'kind' => 'listing', 'part' => 'social', 'status' => 'live', 'live_at' => now(), 'tried_at' => now(), 'terms' => Terms::from(['shares' => ['sre' => 5000, $who => 5000], 'release' => 'sold', 'days' => 14, 'check' => 'none'])->toArray()]);
}
