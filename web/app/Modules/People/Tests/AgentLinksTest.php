<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Assistant\Contracts\WebLook;
use App\Modules\Integrations\Contracts\Credentials;
use App\Modules\People\AgentLinks;
use App\Modules\People\Check;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
    app(Settings::class)->set('people.through-agency', false, 'test');
    $this->send = function (array $change = [], Role $as = Role::Agent) {
        $user = User::factory()->create(['name' => 'Priya Private']);
        app(People::class)->join($user, $as);
        $this->role = Membership::query()->where(['user_id' => $user->id, 'role' => $as->value])->sole();

        return $this->actingAs($user)->post("/checks/{$this->role->id}", [
            'business_name' => 'Sample Realty', 'abn' => '51 824 753 556', 'works_in' => ['residential'], 'licence_number' => '012345', 'licence_state' => 'VIC', 'licence_expires_on' => now()->addYear()->toDateString(), 'licence' => UploadedFile::fake()->create('licence.pdf', 100, 'application/pdf'),
            'register_link' => AgentLinks::REGISTERS['VIC'][1], 'portal_link' => 'www.domain.com.au/real-estate-agent/priya-1', 'website_link' => 'https://sample-realty.com.au/team/priya', ...$change,
        ]);
    };
    /** A look on the web that remembers what it was asked. */
    $this->web = new class implements WebLook
    {
        /** @var list<string> */
        public array $asked = [];

        public ?string $says = '{"found": true, "name": "SAMPLE REALTY PTY LTD", "trading": null, "status": "Active", "state": "VIC", "kind": "Australian Private Company"}';

        public function isReady(): bool
        {
            return true;
        }

        public function find(Task $task, string $rules, string $question): ?array
        {
            $this->asked[] = $question;

            return $this->says === null ? null : ['text' => $this->says, 'sources' => [['title' => 'ABN page', 'url' => 'https://example.com/abn']]];
        }
    };
});

it('asks an agent for the three links', function (string $field): void {
    ($this->send)([$field => ''])->assertSessionHasErrors($field);
    expect(Check::query()->count())->toBe(0);
})->with(['register_link', 'portal_link', 'website_link']);

it('takes only the right kind of page for each link', function (string $field, string $link): void {
    ($this->send)([$field => $link])->assertSessionHasErrors($field);
})->with([
    ['register_link', 'https://example.com/register'], ['register_link', 'https://consumer.vic.gov.au.evil.com/x'], ['register_link', 'javascript:alert(1)//x.gov.au'],
    ['portal_link', 'https://www.realestate.com.au/'], ['portal_link', 'https://notdomain.com.au/agent/1'], ['portal_link', 'https://domain.com.au@evil.com/agent/1'], ['portal_link', 'https://evil.com/?domain.com.au/agent'],
    ['website_link', 'https://www.realestate.com.au/agent/priya'], ['website_link', 'http://localhost/team'], ['website_link', 'http://127.0.0.1/team'], ['website_link', 'data:text/html,x'], ['website_link', 'https://bay.com.au:8443/team'],
]);

it('shows the links to SRE, with the website beside each', function (): void {
    ($this->send)()->assertSessionHasNoErrors();
    $check = Check::query()->sole();
    expect($check->portal_link)->toBe('https://www.domain.com.au/real-estate-agent/priya-1');

    $this->actingAs(staff())->get("/admin/approvals/{$check->id}")->assertInertia(fn ($page) => $page
        ->where('check.links.0.host', 'consumer.vic.gov.au')->where('check.links.1.host', 'domain.com.au')->where('check.links.2.url', 'https://sample-realty.com.au/team/priya')
        ->where('check.keeper.1', AgentLinks::REGISTERS['VIC'][1])->where('check.hasAi', false));

    // What came in another way is looked at again before it is shown.
    DB::table('checks')->update(['website_link' => 'javascript:alert(1)']);
    $this->get("/admin/approvals/{$check->id}")->assertInertia(fn ($page) => $page->where('check.links.2.url', null));
});

it('does not ask a buyers agent for a portal, nor others for any link', function (): void {
    ($this->send)(['portal_link' => ''], Role::BuyersAgent)->assertSessionHasNoErrors();
    ($this->send)(['register_link' => 'x', 'portal_link' => '', 'website_link' => '', 'abn' => '53 004 085 616'], Role::Advertiser)->assertSessionHasNoErrors();
    expect(Check::query()->latest('id')->firstOrFail()->register_link)->toBeNull();
});

it('has a register for every state', function (): void {
    expect(array_keys(AgentLinks::REGISTERS))->toEqualCanonicalizing(['VIC', 'NSW', 'QLD', 'WA', 'SA', 'TAS', 'ACT', 'NT']);

    foreach (AgentLinks::REGISTERS as [, $link]) {
        expect(validator(['register_link' => $link], ['register_link' => AgentLinks::rules(Role::Agent)['register_link']])->passes())->toBeTrue();
    }
});

it('asks AI about the number only, and never counts its answer as the register', function (): void {
    $this->app->instance(WebLook::class, $this->web);
    ($this->send)();
    $check = Check::query()->sole();

    $this->postJson("/admin/approvals/{$check->id}/abn-search")->assertNotFound();
    $this->actingAs(staff())->postJson("/admin/approvals/{$check->id}/abn-search")->assertOk()->assertJson(['found' => true, 'name' => 'SAMPLE REALTY PTY LTD', 'sources' => [['url' => 'https://example.com/abn']]]);
    $this->postJson("/admin/approvals/{$check->id}/abn-search")->assertOk();

    expect($this->web->asked)->toBe(['ABN 51 824 753 556 (51824753556)'])->and($check->refresh()->abn_result)->toBeNull()->and($check->status)->toBe('waiting');
});

it('says so when AI finds nothing or does not answer', function (): void {
    $this->app->instance(WebLook::class, $this->web);
    ($this->send)();
    $check = Check::query()->sole();
    $this->actingAs(staff());

    $this->web->says = null;
    $this->postJson("/admin/approvals/{$check->id}/abn-search")->assertStatus(503);
    $this->web->says = 'I think it is a shop.';
    $this->postJson("/admin/approvals/{$check->id}/abn-search")->assertStatus(503);
    $this->web->says = '{"found": false, "name": "GUESS PTY LTD"}';
    $this->postJson("/admin/approvals/{$check->id}/abn-search")->assertOk()->assertJson(['found' => false, 'name' => null, 'sources' => []]);
});

it('asks the register again when it was off', function (): void {
    ($this->send)();
    $check = Check::query()->sole();
    $this->actingAs(staff())->post("/admin/approvals/{$check->id}/register")->assertSessionHasErrors('abn');

    $this->mock(Credentials::class)->shouldReceive('for')->andReturn(['guid' => 'test']);
    Http::fake(['abr.business.gov.au/*' => Http::response('callback({"Abn":"51824753556","AbnStatus":"Active","EntityName":"SAMPLE REALTY"})')]);
    $this->post("/admin/approvals/{$check->id}/register")->assertSessionHasNoErrors();
    expect($check->refresh()->abn_result['name'] ?? null)->toBe('SAMPLE REALTY');
});

it('searches the web with Claude, and needs a source', function (): void {
    Cache::flush();
    $this->mock(Credentials::class)->shouldReceive('for')->andReturn(['api_key' => 'test']);
    $said = fn (array $blocks): array => ['content' => $blocks, 'stop_reason' => 'end_turn', 'usage' => ['input_tokens' => 100, 'output_tokens' => 20, 'server_tool_use' => ['web_search_requests' => 1]]];
    $text = ['type' => 'text', 'text' => '{"found": true}'];
    Http::fakeSequence('api.anthropic.com/*')
        ->push($said([['type' => 'server_tool_use', 'name' => 'web_search'], ['type' => 'web_search_tool_result', 'content' => [['type' => 'web_search_result', 'url' => 'https://example.com/a', 'title' => '<b>A</b>'], ['type' => 'web_search_result', 'url' => 'javascript:x', 'title' => 'B']]], $text]))
        ->push($said([['type' => 'web_search_tool_result', 'content' => ['type' => 'web_search_tool_result_error', 'error_code' => 'unavailable']], $text]))
        ->pushStatus(500);

    $web = app(WebLook::class);
    expect($web->find(Task::AbnLook, 'Rules.', 'ABN 1'))->toBe(['text' => '{"found": true}', 'sources' => [['title' => 'A', 'url' => 'https://example.com/a']]])
        ->and($web->find(Task::AbnLook, 'Rules.', 'ABN 1'))->toBeNull()->and($web->find(Task::AbnLook, 'Rules.', 'ABN 1'))->toBeNull();
    Http::assertSent(fn ($request): bool => $request['tools'][0]['type'] === 'web_search_20250305');
    expect(DB::table('ai_free_days')->where('task', 'abn-look')->value('uses'))->toBe(2);

    app(Settings::class)->set('assistant.free-daily', 0, 'test');
    expect($web->find(Task::AbnLook, 'Rules.', 'ABN 1'))->toBeNull();
    Http::assertSentCount(3);
});
