<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Contacts\CardFile;
use App\Modules\Contacts\Contact;
use App\Modules\Leads\Board;
use App\Modules\Leads\Lead;
use App\Modules\Leads\Stage;
use App\Modules\People\Agency;
use App\Modules\People\Contracts\Memberships;
use App\Modules\People\People;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

const CRM = "Contact ID,First Name,Last Name,Email,Mobile,Tags,Date of Birth,Settlement Date,Suburb,Agent,Unsubscribed\n"
    ."R1,Maya,Wright,Maya@Example.test,0412 000 111,\"past buyers, VIP\",12/04/1980,15/03/2024,Geelong,Noah Reid,No\n"
    ."R2,Leo,Grant,leo@example.test,,Landlord,,,Torquay,Priya Shah,Yes\n"
    ."R3,,,,,Buyer,,,,,\n";

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-06-02 10:00', 'Australia/Melbourne'));

    foreach (['module.contacts', 'module.tasks', 'module.campaigns', 'leads.on'] as $one) {
        app(Features::class)->change($one, Audience::Everyone, 'test');
    }

    $this->boss = User::factory()->create(['name' => 'Olivia Hart']);
    $this->agency = Agency::query()->create(['name' => 'Coast Realty', 'owner_id' => $this->boss->id]);
    $this->join = function (User $user, Role $role, ?Agency $agency = null): User {
        $user->forceFill(['last_role' => (string) app(People::class)->add($user, $role, $agency, 'active')->id])->save();

        return $user;
    };
    ($this->join)($this->boss, Role::Agency, $this->agency);
    $this->noah = ($this->join)(User::factory()->create(['name' => 'Noah Reid']), Role::Agent, $this->agency);
    $this->priya = ($this->join)(User::factory()->create(['name' => 'Priya Shah']), Role::Agent, $this->agency);
    $this->file = function (string $text): UploadedFile {
        file_put_contents($path = (string) tempnam(sys_get_temp_dir(), 'crm'), $text);

        return new UploadedFile($path, 'contacts.csv', 'text/csv', null, true);
    };
});

it('reads the file of a CRM, with the names that it gives its columns', function (): void {
    ['people' => $people, 'skipped' => $skipped, 'has' => $has] = CardFile::read(CRM);
    expect($people)->toHaveCount(2)->and($skipped)->toBe(1)->and($people[0])->toMatchArray(['name' => 'Maya Wright', 'email' => 'maya@example.test', 'birthday' => '0412', 'suburb' => 'Geelong', 'external_id' => 'R1'])
        ->and((string) $people[0]['bought_on'])->toStartWith('2024-03-15')->and($people[1]['agree'])->toBe('no')->and($has['birthday'])->toBe(1);
});

it('reads a vCard, and says when there is nobody in a file', function (): void {
    ['people' => $people] = CardFile::read("BEGIN:VCARD\r\nVERSION:3.0\r\nFN:Ben Ross\r\nEMAIL;TYPE=HOME:ben@example.test\r\nTEL;TYPE=CELL:+61 412 345 678\r\nBDAY:1975-12-01\r\nEND:VCARD\r\n");
    expect($people)->toHaveCount(1)->and($people[0])->toMatchArray(['name' => 'Ben Ross', 'email' => 'ben@example.test', 'birthday' => '1201']);
    CardFile::read("a,b\n1,2\n");
})->throws(RuntimeException::class, 'The first row must name the columns');

it('shows what is in the file, asks who they are, and gives each person to their agent', function (): void {
    $this->actingAs($this->boss)->postJson('/contacts/file/look', ['file' => ($this->file)(CRM)])->assertOk()->assertJson(['total' => 2, 'skipped' => 1, 'no' => 1])->assertJsonPath('some.0.tags', ['Past buyer', 'VIP']);
    expect(Contact::query()->count())->toBe(0);
    $this->postJson('/contacts/file', ['file' => ($this->file)(CRM)])->assertJsonValidationErrors(['agree' => 'Say who these people are.']);
    $this->post('/contacts/file', ['file' => ($this->file)(CRM), 'agree' => 'client'])->assertSessionHas('message', '2 new contacts.');
    [$maya, $leo] = Contact::query()->orderBy('external_id')->get()->all();
    // Leo said no in the CRM. That stays, whatever someone presses here.
    expect($maya->only(['agent_id', 'agree', 'agency_id']))->toBe(['agent_id' => $this->noah->id, 'agree' => 'client', 'agency_id' => $this->agency->id])->and($leo->agree)->toBe('no')->and($leo->agent_id)->toBe($this->priya->id);
    $this->post('/contacts/file', ['file' => ($this->file)(CRM), 'agree' => 'yes'])->assertSessionHas('message', '0 new contacts. 2 had nothing new.');
    expect(Contact::query()->count())->toBe(2)->and($leo->fresh()->agree)->toBe('no')->and(DB::table('audit_log')->where('action', 'contacts.imported')->count())->toBe(2);
});

it('shows an agent only their own people, and the owner everyone', function (): void {
    $this->actingAs($this->boss)->post('/contacts/file', ['file' => ($this->file)(CRM), 'agree' => 'client']);
    $leo = Contact::query()->where('external_id', 'R2')->sole();
    $this->get('/contacts')->assertInertia(fn ($page) => $page->component('contacts/index')->where('counts.total', 2)->has('people', 2)->where('mayExport', true)->has('byAgent', 2));
    $this->actingAs($this->noah)->get('/contacts')->assertInertia(fn ($page) => $page->where('counts.total', 1)->where('people.0.name', 'Maya Wright')->where('mayExport', false));
    $this->getJson("/contacts/{$leo->id}")->assertNotFound();
    $this->putJson("/contacts/{$leo->id}", ['name' => 'x', 'email' => 'x@example.test', 'agree' => 'yes'])->assertNotFound();
    $this->deleteJson("/contacts/{$leo->id}")->assertNotFound();
    $this->postJson('/contacts', ['name' => 'Leo', 'email' => 'leo@example.test', 'agree' => 'ask'])->assertJsonValidationErrors(['email' => 'A colleague has this contact already.']);
    $other = ($this->join)(User::factory()->create(), Role::Agency, Agency::query()->create(['name' => 'Other', 'owner_id' => User::factory()->create()->id]));
    $this->actingAs($other)->getJson("/contacts/{$leo->id}")->assertNotFound();
});

it('adds, finds, changes and removes one, with notes', function (): void {
    $this->actingAs($this->noah)->post('/contacts', ['name' => 'Ada Low', 'phone' => '+61 412 999 888', 'birthday' => '29 February', 'agree' => 'yes', 'tags' => ['past buyers'], 'note' => 'Likes tea'])->assertRedirect('/contacts');
    $ada = Contact::query()->sole();
    expect($ada->birthday)->toBe('0229')->and($ada->tags)->toBe(['Past buyer'])->and($ada->agent_id)->toBe($this->noah->id);
    $this->get('/contacts?search=0412 999')->assertInertia(fn ($page) => $page->has('people', 1));
    $this->get('/contacts?search=100%')->assertInertia(fn ($page) => $page->has('people', 0));
    $this->get('/contacts?tag=Past buyer')->assertInertia(fn ($page) => $page->has('people', 1));
    $this->postJson("/contacts/{$ada->id}/notes", ['words' => 'Call after five'])->assertOk()->assertJsonPath('notes.0.words', 'Call after five')->assertJsonPath('birthday', '29 February');
    $this->put("/contacts/{$ada->id}", ['name' => 'Ada Lowe', 'phone' => '0412 999 888', 'agree' => 'no'])->assertSessionHas('message', 'Saved.');
    expect($ada->fresh()->only(['name', 'agree']))->toBe(['name' => 'Ada Lowe', 'agree' => 'no']);
    $this->delete("/contacts/{$ada->id}");
    expect(Contact::query()->count())->toBe(0)->and(DB::table('contact_notes')->count())->toBe(0);
});

it('brings in people from leads, who get no campaigns until they agree', function (): void {
    $board = Board::ofAgency($this->agency->id);
    $stage = Board::stages($board)->first() ?? Stage::query()->where('board', $board)->firstOrFail();
    Lead::query()->create(['board' => $board, 'stage_id' => $stage->id, 'kind' => 'home', 'about' => '1 Bay Road', 'agent_id' => $this->noah->id, 'name' => 'Ivy Moss', 'email' => 'ivy@example.test', 'agreed' => 'x', 'moved_at' => now()]);
    $this->actingAs($this->noah)->get('/contacts')->assertInertia(fn ($page) => $page->where('missing.total', 1)->where('missing.some.0.name', 'Ivy Moss'));
    $this->post('/contacts/known')->assertSessionHas('message', '1 new contact.');
    $ivy = Contact::query()->sole();
    expect($ivy->agree)->toBe('ask')->and($ivy->source)->toBe('lead');
    $this->get('/contacts')->assertInertia(fn ($page) => $page->where('missing.total', 0));
});

it('gives everybody one book for all their own roles, apart from the one of an agency', function (): void {
    $user = User::factory()->create();
    app(Memberships::class)->join($user, Role::Buyer);
    $this->actingAs($user)->post('/contacts', ['name' => 'Aunt May', 'phone' => '0400 111 222', 'agree' => 'no'])->assertSessionHasNoErrors();
    app(Memberships::class)->join($user, Role::Socialiser);
    app(CurrentRole::class)->refresh();
    $this->get('/contacts')->assertOk()->assertInertia(fn ($page) => $page->where('people.0.name', 'Aunt May')->where('isWork', false)->where('hasAgency', false));

    // As an agent of an agency, only the people of the agency are there.
    $member = app(People::class)->add($user, Role::Agent, $this->agency, 'active');
    $user->forceFill(['last_role' => (string) $member->id])->save();
    app(CurrentRole::class)->refresh();
    $this->get('/contacts')->assertOk()->assertInertia(fn ($page) => $page->has('people', 0)->where('hasAgency', true));
});

it('gives the owner a file that a spreadsheet cannot run', function (): void {
    Contact::query()->create(['agency_id' => $this->agency->id, 'name' => '=HYPERLINK("x")', 'phone' => '+61 412 000 111', 'agree' => 'yes']);
    $text = $this->actingAs($this->boss)->withSession(['auth.password_confirmed_at' => time(), 'recent_sign_in_at' => now()->getTimestamp()])->get('/contacts/file');
    $text->isRedirect() ? expect($text->headers->get('Location'))->toContain('confirm') : expect($text->streamedContent())->not->toContain("\n=HYPERLINK")->not->toContain(',"=');
    $this->actingAs($this->noah)->get('/contacts/file')->assertStatus($text->isRedirect() ? 302 : 403);
});

it('forgets someone from a lead after two years', function (): void {
    foreach (['old' => now()->subDay(), 'new' => now()->addDay(), 'crm' => null] as $name => $until) {
        Contact::query()->create(['agency_id' => $this->agency->id, 'name' => $name, 'email' => "{$name}@example.test", 'until' => $until]);
    }

    $this->artisan('contacts:forget')->assertSuccessful();
    expect(Contact::query()->orderBy('id')->pluck('name')->all())->toBe(['new', 'crm']);
});
