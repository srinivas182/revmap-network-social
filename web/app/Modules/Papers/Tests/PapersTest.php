<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Leads\Lead;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Messages\LetterMail;
use App\Modules\Papers\Paper;
use App\Modules\Papers\PapersSamples;
use App\Modules\People\Agency;
use App\Modules\People\People;
use App\Modules\Search\Folder;
use App\Modules\Search\FolderFile;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
    foreach (['module.papers', 'leads.on', 'site.public', 'search.site'] as $switch) {
        app(Features::class)->change($switch, Audience::Everyone, 'test');
    }
    $this->agency = Agency::query()->create(['name' => 'Bay Realty', 'owner_id' => User::factory()->create()->id]);
    $this->mia = User::factory()->create(['name' => 'Mia Chen']);
    $this->mia->forceFill(['last_role' => (string) app(People::class)->add($this->mia, Role::Agent, $this->agency, 'active')->id])->save();
    $this->home = app(Listings::class)->save(new Listing(['agency_id' => $this->agency->id, 'agent_id' => $this->mia->id]), ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Road', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 640000], $this->mia);
    $this->add = fn (string $kind, bool $public, bool $sent, ?UploadedFile $file = null) => $this->actingAs($this->mia)->post("/listings/{$this->home->id}/papers", ['kind' => $kind, 'public' => $public, 'sent' => $sent, 'file' => $file ?? UploadedFile::fake()->createWithContent("{$kind}.pdf", PapersSamples::pdf($kind))], ['Accept' => 'application/json']);
    $this->ben = User::factory()->create(['name' => 'Ben Buyer', 'email' => 'ben@example.test']);
    app(People::class)->join($this->ben, Role::Buyer);
    $this->ask = fn (User $user) => $this->actingAs($user)->postJson("/papers/home/{$this->home->id}", ['agree' => true, 'agreement' => $this->getJson("/papers/home/{$this->home->id}")->json('agreement')]);
});

it('shows each document only to whom the agent chose', function (): void {
    ($this->add)('price', true, false)->assertOk();
    ($this->add)('contract', false, true)->assertOk();
    ($this->add)('other', false, false)->assertOk()->assertJsonPath('papers.2.public', false);
    [$price, $contract, $other] = Paper::query()->orderBy('id')->get()->all();
    expect(Storage::disk('local')->get($contract->path))->not->toContain('contract');

    auth()->logout();
    $this->getJson("/papers/home/{$this->home->id}")->assertOk()->assertJsonCount(1, 'open')->assertJsonPath('open.0.label', 'Price statement or price guide')->assertJsonPath('ask', ['Contract of sale'])->assertJsonMissing(['Other']);
    expect($this->get("/papers/{$price->id}/file")->assertOk()->getContent())->toContain('%PDF');
    $this->get("/papers/{$contract->id}/file")->assertNotFound();
    $this->get("/papers/{$other->id}/file")->assertNotFound();
    $this->postJson("/papers/home/{$this->home->id}")->assertUnauthorized();

    // Another agent sees nothing, and changes nothing.
    $tom = User::factory()->create();
    $tom->forceFill(['last_role' => (string) app(People::class)->add($tom, Role::Agent, Agency::query()->create(['name' => 'Hill Homes', 'owner_id' => $tom->id]), 'active')->id])->save();
    $this->actingAs($tom)->getJson("/listings/{$this->home->id}/papers")->assertNotFound();
    $this->putJson("/papers/{$other->id}", ['public' => true])->assertNotFound();
    $this->deleteJson("/papers/{$other->id}")->assertNotFound();
    $this->get("/papers/{$other->id}/file")->assertNotFound();

    // Changed later.
    $this->actingAs($this->mia)->putJson("/papers/{$price->id}", ['public' => false])->assertOk();
    auth()->logout();
    $this->get("/papers/{$price->id}/file")->assertNotFound();
    // A home that nobody may see shows no document either.
    $this->actingAs($this->mia)->putJson("/papers/{$price->id}", ['public' => true]);
    $this->home->update(['status' => 'withdrawn']);
    auth()->logout();
    $this->get("/papers/{$price->id}/file")->assertNotFound();
});

it('refuses a file that is no document', function (): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'sre');
    file_put_contents($path, '<?php echo 1;');
    ($this->add)('contract', false, true, new UploadedFile($path, 'contract.pdf', 'application/pdf', null, true))->assertJsonValidationErrors('file');
    $this->postJson("/listings/{$this->home->id}/papers", ['public' => false, 'sent' => false])->assertJsonValidationErrors(['file', 'kind']);
});

it('puts the documents in one folder of the buyer, and tells the agent', function (): void {
    ($this->add)('contract', false, true);
    ($this->add)('other', false, false);
    $this->actingAs($this->ben)->postJson("/papers/home/{$this->home->id}", ['agree' => false, 'agreement' => 'x'])->assertJsonValidationErrors(['agree', 'agreement']);
    $folder = ($this->ask)($this->ben)->assertOk()->json('folder');
    $one = Folder::query()->findOrFail($folder);
    expect($one->only(['user_id', 'home_id']))->toBe(['user_id' => $this->ben->id, 'home_id' => $this->home->id])
        ->and(FolderFile::query()->where('folder_id', $folder)->pluck('name')->all())->toBe(['contract.pdf'])
        ->and(DB::table('saved_homes')->where('folder_id', $folder)->pluck('listing_id')->all())->toBe([$this->home->id])
        ->and(Lead::query()->sole()->only(['person_id', 'agent_id', 'name']))->toBe(['person_id' => $this->ben->id, 'agent_id' => $this->mia->id, 'name' => 'Ben Buyer'])
        ->and(DB::table('alerts')->where(['user_id' => $this->mia->id, 'title' => 'Ben Buyer asked for the documents'])->count())->toBe(1);
    Mail::assertQueued(LetterMail::class, fn (LetterMail $mail): bool => $mail->hasTo('ben@example.test') && str_contains(implode(' ', $mail->letter->lines), 'Contract of sale'));
    expect($this->actingAs($this->ben)->get('/saved/files/'.FolderFile::query()->value('id'))->assertOk()->getContent())->toContain('%PDF');

    // A second press: no second folder, copy, email or enquiry. A new document comes in.
    ($this->add)('pest', false, true);
    expect(($this->ask)($this->ben)->json('folder'))->toBe($folder)->and(FolderFile::query()->count())->toBe(2)->and(Lead::query()->count())->toBe(1);
    // One to the buyer, one to the agent.
    Mail::assertQueued(LetterMail::class, 2);
});

it('gives the documents after joining, and never because somebody opened a link', function (): void {
    ($this->add)('contract', false, true);
    auth()->logout();
    $words = $this->getJson("/papers/home/{$this->home->id}")->json('agreement');
    expect($this->get("/papers/get/{$this->home->id}")->headers->get('Location'))->toContain('?papers=1#documents');
    $this->actingAs($this->ben)->get("/papers/get/{$this->home->id}");
    expect(Folder::query()->where('home_id', $this->home->id)->count())->toBe(0);

    auth()->logout();
    $this->post("/papers/join/{$this->home->id}", ['way' => 'join', 'agreement' => $words])->assertRedirect('/join?role=buyer')->assertSessionHas('url.intended', url("/papers/get/{$this->home->id}"));
    $this->actingAs($this->ben)->get("/papers/get/{$this->home->id}")->assertRedirect('/saved/folders/'.Folder::query()->where('home_id', $this->home->id)->value('id').'?tab=files');
});

it('says that a buyer is not interested when the folder goes', function (): void {
    ($this->add)('contract', false, true);
    $folder = ($this->ask)($this->ben)->json('folder');
    $this->actingAs($this->ben)->delete("/saved/folders/{$folder}")->assertRedirect('/saved');
    $lead = Lead::query()->with('stage')->sole();
    expect($lead->stage->kind)->toBe('lost')->and($lead->lost_why)->toBe('Not interested')
        ->and(DB::table('lead_events')->where('lead_id', $lead->id)->pluck('words')->implode(' '))->toContain('Property folder deleted on '.now('Australia/Melbourne')->format('j F Y'))
        ->and(DB::table('alerts')->where(['user_id' => $this->mia->id, 'title' => 'This buyer is no longer interested in this property'])->count())->toBe(1);
    $this->actingAs($this->mia)->getJson("/listings/{$this->home->id}/papers")->assertJsonPath('asks', 0)->assertJsonPath('left', 1);
});
