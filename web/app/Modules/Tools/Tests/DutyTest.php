<?php

declare(strict_types=1);

use App\Modules\Tools\Duty;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Support\Facades\DB;

it('works out stamp duty as the states publish it', function (string $state, int $price, string $who, bool $isNew, int $sum): void {
    expect((new Duty)->of($state, $price, $who, $isNew)['sum'])->toBe($sum);
})->with([
    ['VIC', 500_000, 'let', false, 25_070], ['VIC', 500_000, 'live', false, 21_970], ['VIC', 960_000, 'live', false, 52_670], ['VIC', 1_000_000, 'let', false, 55_000], ['VIC', 2_500_000, 'let', false, 142_500],
    ['VIC', 600_000, 'first', false, 0], ['VIC', 700_000, 'first', false, 24_713], ['VIC', 800_000, 'first', false, 43_070],
    ['NSW', 1_000_000, 'let', false, 39_187], ['NSW', 800_000, 'first', false, 0], ['NSW', 4_000_000, 'let', false, 203_237],
    ['QLD', 750_000, 'let', false, 26_775], ['QLD', 695_000, 'first', false, 0], ['QLD', 750_000, 'live', false, 19_600], ['QLD', 750_000, 'first', false, 10_925], ['QLD', 900_000, 'first', true, 0],
    ['WA', 600_000, 'first', false, 0], ['WA', 700_000, 'first', false, 16_150], ['WA', 750_000, 'live', false, 29_741],
    ['SA', 500_000, 'let', false, 21_330], ['SA', 1_000_000, 'let', false, 48_830], ['SA', 700_000, 'first', true, 0], ['SA', 700_000, 'first', false, 32_330],
    ['TAS', 750_000, 'live', false, 28_935], ['TAS', 550_000, 'first', false, 20_373], ['ACT', 750_000, 'live', false, 19_208], ['ACT', 750_000, 'let', false, 22_200], ['ACT', 900_000, 'first', false, 0],
    ['NT', 500_000, 'live', false, 23_929], ['NT', 750_000, 'let', false, 37_125], ['NT', 525_000, 'let', false, 25_988],
]);

it('says that New South Wales asks less than the sum for some first homes', function (): void {
    expect((new Duty)->of('NSW', 900_000, 'first'))->toMatchArray(['isMost' => true]);
});

it('opens the calculators for anyone, and lets HQ change a table', function (): void {
    $this->get('/calculators')->assertNotFound();
    app(Features::class)->change('module.tools', Audience::Everyone, 'test');
    $this->get('/calculators?price=900000&state=QLD')->assertOk()->assertInertia(fn ($page) => $page->where('price', 900000)->where('state', 'QLD'));
    $this->getJson('/calculators/duty?state=VIC&price=500000&who=let')->assertJson(['sum' => 25070, 'checked' => '2026-12-26'])->assertJsonCount(8, 'states')->assertJsonPath('states.2.sum', 15925);
    $this->getJson('/calculators/duty?state=XX&price=1&who=let')->assertUnprocessable();
    $id = DB::table('duty_rates')->where(['state' => 'TAS', 'kind' => 'all'])->value('id');
    $this->actingAs(staff())->get('/admin/duty')->assertOk();
    $this->put("/admin/duty/{$id}", ['bands' => [['over' => 1000, 'base' => 10, 'per' => 5], ['over' => 0, 'base' => 10, 'per' => 0]], 'source' => 'https://www.sro.tas.gov.au/x'])->assertSessionHasNoErrors();
    $this->getJson('/calculators/duty?state=TAS&price=2000&who=let')->assertJson(['sum' => 60]);
});

it('counts many homes at once with the same tables', function (): void {
    app(Features::class)->change('module.tools', Audience::Everyone, 'test');
    $one = $this->getJson('/calculators/duty?state=VIC&price=613000&who=live')->json('sum');
    $this->getJson('/calculators/homes?who=live&homes=VIC:613000,NSW:900000')->assertOk()->assertJsonPath('VIC:613000.sum', $one)->assertJsonCount(2);
    $this->getJson('/calculators/homes?who=live&homes=XX:1')->assertUnprocessable();
    $this->getJson('/calculators/homes?who=live&homes='.implode(',', array_map(fn (int $at): string => 'VIC:'.(600000 + $at), range(1, 41))))->assertUnprocessable();
});

it('says why a choice changes nothing, so no button seems broken', function (): void {
    app(Features::class)->change('module.tools', Audience::Everyone, 'test');
    $words = fn (string $state, string $who, int $price = 300_000): string => implode(' ', $this->getJson("/calculators/duty?state={$state}&price={$price}&who={$who}")->assertOk()->json('notes'));
    expect($words('SA', 'live'))->toBe('South Australia takes the same duty at this price if you live in it or rent it out.')->and($words('SA', 'let'))->toBe($words('SA', 'live'))
        ->and($words('SA', 'first'))->toBe('South Australia helps with a new first home only.')
        ->and($words('VIC', 'live'))->toBe('With the lower rate for a home that you live in.')->and($words('VIC', 'let'))->toBe('The lower rate is only for a home that you live in.')
        ->and($words('VIC', 'let', 900_000))->toContain('takes the same duty');
});
