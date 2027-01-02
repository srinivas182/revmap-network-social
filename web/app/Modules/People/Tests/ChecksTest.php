<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Integrations\Integration;
use App\Modules\Messages\LetterMail;
use App\Modules\People\Abn;
use App\Modules\People\AgentProfile;
use App\Modules\People\Check;
use App\Modules\People\CheckDocument;
use App\Modules\People\Membership;
use App\Modules\People\People;
use App\Platform\Roles\Role;
use App\Platform\Settings\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

const GOOD_ABN = '51 824 753 556';

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
    // Here SRE looks at everyone itself. TestDayThreeTest has the way through an agency.
    app(Settings::class)->set('people.through-agency', false, 'test');
});

function person(Role $role): User
{
    $user = User::factory()->create();
    app(People::class)->join($user, $role);

    return $user;
}

function roleOf(User $user, Role $role): Membership
{
    return Membership::query()->where(['user_id' => $user->id, 'role' => $role->value])->sole();
}

/** @return array<string, mixed> */
function licence(array $change = []): array
{
    return [...['business_name' => 'Sample Realty', 'abn' => GOOD_ABN, 'works_in' => ['residential'], 'licence_number' => '012345', 'licence_state' => 'VIC', 'licence_expires_on' => now()->addYear()->toDateString(), 'register_link' => 'https://www.consumer.vic.gov.au/businesses/licensed-businesses/estate-agents/public-register', 'portal_link' => 'https://www.realestate.com.au/agent/noah-reid-12345', 'website_link' => 'https://www.bayrealty.com.au/team/noah', 'licence' => UploadedFile::fake()->create('licence.pdf', 100, 'application/pdf')], ...$change];
}

it('knows a real ABN', function (string $abn, ?string $clean): void {
    expect(Abn::tidy($abn))->toBe($clean);
})->with([[GOOD_ABN, '51824753556'], ['51824753557', null], ['123', null], ['00000000000', null]]);

it('takes an agency from details to approved', function (): void {
    $user = person(Role::Agency);
    $role = roleOf($user, Role::Agency);
    $this->actingAs($user)->get('/team')->assertRedirect('/checks');
    $this->post("/checks/{$role->id}", licence())->assertRedirect("/checks/{$role->id}");
    $this->get('/team')->assertRedirect('/checks');

    $check = Check::query()->sole();
    $this->actingAs(staff());
    $this->post("/admin/approvals/{$check->id}", ['decision' => 'approved'])->assertSessionHasErrors('checked');
    $this->post("/admin/approvals/{$check->id}", ['decision' => 'approved', 'checked' => true])->assertRedirect('/admin/approvals');
    $this->post("/admin/approvals/{$check->id}", ['decision' => 'refused', 'reason' => 'Changed my mind'])->assertConflict();

    expect($role->refresh()->status)->toBe('active')->and($role->agency?->name)->toBe('Sample Realty');
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo($user->email) && $mail->letter->title === 'You are approved');
    $this->actingAs($user)->get('/team')->assertOk();
});

it('says what is missing and lets the person send it again', function (): void {
    $user = person(Role::Agent);
    $role = roleOf($user, Role::Agent);
    $this->actingAs($user)->post("/checks/{$role->id}", licence());
    $check = Check::query()->sole();
    $this->actingAs(staff())->post("/admin/approvals/{$check->id}", ['decision' => 'more'])->assertSessionHasErrors('reason');
    $this->post("/admin/approvals/{$check->id}", ['decision' => 'more', 'reason' => 'Send the back of the licence.']);
    expect($role->refresh()->status)->toBe('more');

    $this->actingAs($user)->post("/checks/{$role->id}", licence());
    expect($role->refresh()->status)->toBe('waiting')->and(Check::query()->where('status', 'waiting')->count())->toBe(1);
});

it('opens a local advertiser with a live ABN by itself', function (string $status, string $result): void {
    Integration::query()->create(['service' => 'abn-lookup', 'credentials' => ['guid' => 'x'], 'is_on' => true]);
    Http::fake(['abr.business.gov.au/*' => Http::response('callback({"Abn":"51824753556","AbnStatus":"'.$status.'","EntityName":"SAMPLE PLUMBING","BusinessName":[]})')]);
    $user = person(Role::Advertiser);
    $role = roleOf($user, Role::Advertiser);
    $this->actingAs($user)->post("/checks/{$role->id}", ['business_name' => 'Sample Plumbing', 'abn' => GOOD_ABN]);

    expect($role->refresh()->status)->toBe($result);
})->with([['Active', 'active'], ['Cancelled', 'waiting']]);

it('keeps files private and unreadable on disk', function (): void {
    $user = person(Role::Agent);
    $this->actingAs($user)->post('/checks/'.roleOf($user, Role::Agent)->id, licence(['licence' => UploadedFile::fake()->createWithContent('licence.pdf', '%PDF-1.4 secret words')]));
    $document = CheckDocument::query()->sole();

    expect(Storage::disk('local')->get($document->path))->not->toContain('secret words');
    expect($this->get("/documents/{$document->id}")->assertOk()->getContent())->toContain('secret words');
    $this->actingAs(person(Role::Agent))->get("/documents/{$document->id}")->assertNotFound();
    $this->actingAs(User::factory()->staff()->create(['staff_areas' => ['people']]))->get("/documents/{$document->id}")->assertNotFound();
    $this->actingAs(staff())->get("/documents/{$document->id}")->assertOk();
    $this->assertDatabaseHas('audit_log', ['action' => 'document.opened']);
});

it('refuses a file that only pretends to be a photo', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'sre');
    file_put_contents($path, '<?php echo 1;');
    $user = person(Role::Agent);
    $this->actingAs($user)->post('/checks/'.roleOf($user, Role::Agent)->id, licence(['licence' => new UploadedFile($path, 'licence.jpg', 'image/jpeg', null, true)]))->assertSessionHasErrors('licence');
});

it('reminds before a licence ends, then pauses the role', function (): void {
    $user = person(Role::Agent);
    $role = roleOf($user, Role::Agent);
    $role->update(['status' => 'active', 'licence_expires_on' => today()->addDays(7)]);
    $this->artisan('people:follow-licences')->assertSuccessful();
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->letter->subject === 'Your licence ends in 7 days');

    $this->travel(8)->days();
    $this->artisan('people:follow-licences');
    expect($role->refresh()->status)->toBe('paused');
});

it('deletes ID files 30 days after the decision and keeps the licence', function (): void {
    $user = person(Role::Agent);
    $this->actingAs($user)->post('/checks/'.roleOf($user, Role::Agent)->id, licence(['id' => UploadedFile::fake()->image('id.jpg')]));
    $check = Check::query()->sole();
    $check->update(['status' => 'approved', 'decided_at' => now()]);
    $this->travel(31)->days();
    $this->artisan('people:follow-licences');

    expect(CheckDocument::query()->pluck('kind')->all())->toBe(['licence']);
});

it('stops people approving themselves', function (): void {
    $user = User::factory()->staff()->create();
    app(People::class)->join($user, Role::Agent);
    $role = roleOf($user, Role::Agent);
    $this->actingAs($user)->post("/checks/{$role->id}", licence());
    $this->post('/admin/approvals/'.Check::query()->sole()->id, ['decision' => 'approved', 'checked' => true])->assertForbidden();
});

it('takes a licence from one person and an ABN from one agency, and tells HQ about a shared ABN', function (): void {
    $send = fn (User $user, Role $role, array $with = []) => $this->actingAs($user)->post('/checks/'.roleOf($user, $role)->id, licence($with));
    $send($first = person(Role::Agent), Role::Agent, ['licence_number' => '076 543-L'])->assertSessionHasNoErrors();
    // The same person may correct their own details.
    $send($first, Role::Agent, ['licence_number' => '076543L'])->assertSessionHasNoErrors();
    $send($second = person(Role::Agent), Role::Agent, ['licence_number' => '076543l'])->assertSessionHasErrors('licence_number');
    $send($second, Role::Agent, ['licence_number' => '076543L', 'licence_state' => 'NSW'])->assertSessionHasNoErrors();
    $this->actingAs(staff())->get('/admin/approvals/'.Check::query()->latest('id')->value('id'))->assertInertia(fn ($page) => $page->where('check.sameAbn', ["{$first->name}, Agent"]));

    $send(person(Role::Agency), Role::Agency)->assertSessionHasNoErrors();
    $send(person(Role::Agency), Role::Agency, ['licence_number' => '99'])->assertSessionHasErrors('abn');
});

it('asks who sells or manages homes what they work with, and lets them change it', function (): void {
    $user = person(Role::Agent);
    $role = roleOf($user, Role::Agent);
    $this->actingAs($user)->get("/checks/{$role->id}")->assertInertia(fn ($page) => $page->has('fields', 3)->where('worksIn', []));
    $this->post("/checks/{$role->id}", [...licence(), 'works_in' => []])->assertSessionHasErrors('works_in');
    $this->post("/checks/{$role->id}", licence(['works_in' => ['boats']]))->assertSessionHasErrors('works_in.0');
    $this->post("/checks/{$role->id}", licence(['works_in' => ['commercial', 'rural']]))->assertSessionHasNoErrors();
    expect(AgentProfile::query()->findOrFail($user->id)->works_in)->toBe(['commercial', 'rural']);
    $this->actingAs(staff())->get('/admin/approvals/'.Check::query()->sole()->id)->assertInertia(fn ($page) => $page->where('check.worksIn', ['Commercial', 'Rural']));
    $role->update(['status' => 'active']);
    $this->actingAs($user)->get('/profile')->assertInertia(fn ($page) => $page->where('me.worksIn', ['commercial', 'rural'])->has('me.fields', 3));
    $this->post('/profile', ['works_in' => ['residential'], 'is_shown' => true])->assertSessionHasNoErrors();
    expect(AgentProfile::query()->findOrFail($user->id)->works_in)->toBe(['residential']);
    // A local business is not asked.
    $shop = person(Role::Advertiser);
    $this->actingAs($shop)->get('/checks/'.roleOf($shop, Role::Advertiser)->id)->assertInertia(fn ($page) => $page->has('fields', 0));
});
