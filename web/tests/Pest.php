<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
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
