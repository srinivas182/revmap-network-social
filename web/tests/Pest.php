<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Messages\LetterMail;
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
