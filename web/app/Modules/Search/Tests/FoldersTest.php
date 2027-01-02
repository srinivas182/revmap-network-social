<?php

declare(strict_types=1);

namespace App\Modules\Search\Tests;

use App\Models\User;
use App\Modules\Listings\Listing;
use App\Modules\Listings\Listings;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Search\Folder;
use App\Modules\Search\FolderFile;
use App\Modules\Search\Invited;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
    app(Features::class)->change('search.site', Audience::Everyone, 'test');
    [$this->mia, $this->tom, $this->eve] = [User::factory()->create(['name' => 'Mia Chen', 'email' => 'mia@example.test']), User::factory()->create(['name' => 'Tom Hale', 'email' => 'tom@example.test']), User::factory()->create()];
    $this->home = app(Listings::class)->save(new Listing, ['kind' => 'residential', 'category' => 'House', 'status' => 'active', 'street_number' => '1', 'street' => 'Bay Rd', 'suburb' => 'Geelong', 'state' => 'VIC', 'postcode' => '3220', 'price' => 700000, 'beds' => 3, 'published_at' => now()], null);
    $this->actingAs($this->mia)->postJson("/saved/homes/{$this->home->id}", ['on' => true]);
    $this->folder = Folder::query()->sole();
    $this->at = "/saved/folders/{$this->folder->id}";
    $this->join = fn (User $user, string $level, array $with = []) => DB::table('saved_folder_people')->insert(['folder_id' => $this->folder->id, 'user_id' => $user->id, 'level' => $level, 'created_at' => now(), ...$with]);
    $this->paper = fn (User $by, bool $shared) => $this->actingAs($by)->post("{$this->at}/files", ['file' => UploadedFile::fake()->createWithContent('plan.pdf', "%PDF-1.4\nSECRET\n%%EOF"), 'name' => 'Building report', 'tag' => 'building', 'shared' => $shared]);
});

it('invites by email, for that email alone, once', function (): void {
    $this->mock(Messenger::class)->shouldReceive('canEmail')->andReturnTrue()->shouldReceive('email')->andReturnUsing(function (string $to, $letter): void {
        [$this->to, $this->link] = [$to, $letter->link];
    });

    $invite = fn (array $with = []) => $this->actingAs($this->mia)->post("{$this->at}/invites", ['name' => 'Tom Hale', 'email' => 'Tom@example.test', 'kin' => 'legal', 'level' => 'add', ...$with]);
    $invite(['email' => 'mia@example.test'])->assertSessionHasErrors('email');
    $invite(['name' => 'Win at www.bad.test'])->assertSessionHasErrors('name');
    $invite()->assertSessionHasNoErrors();
    expect($this->to)->toBe('tom@example.test');
    $path = Str::after($this->link, url('/'));
    $this->actingAs($this->eve)->get($path)->assertRedirect('/saved');
    expect(DB::table('saved_folder_people')->count())->toBe(0);
    $this->actingAs($this->tom)->get($path)->assertRedirect($this->at);
    expect(DB::table('saved_folder_people')->first())->level->toBe('add')->kin->toBe('legal');
    $this->get($path)->assertGone();
    $invite()->assertSessionHasErrors('email');
});

it('lets each person do what their level says, and no more', function (): void {
    ($this->join)($this->tom, 'view');
    $this->actingAs($this->eve)->get($this->at)->assertNotFound();
    $this->actingAs($this->tom)->get($this->at)->assertOk()->assertInertia(fn ($page) => $page->has('homes', 1)->where('folder.link', null)->has('invites', 0));
    $this->post("{$this->at}/notes", ['body' => 'Hello'])->assertNotFound();
    $this->post("{$this->at}/invites", ['name' => 'Eve', 'email' => 'eve@example.test', 'level' => 'view'])->assertForbidden();
    $this->put($this->at, ['name' => 'Mine'])->assertForbidden();
    $this->deleteJson('/saved/homes/'.DB::table('saved_homes')->value('id'))->assertNotFound();
    expect($this->getJson('/saved/folders')->json())->toBe([]);

    DB::table('saved_folder_people')->update(['level' => 'add']);
    $this->post("{$this->at}/notes", ['body' => 'Ask about the roof', 'listing' => $this->home->id])->assertSessionHasNoErrors();
    $this->post("{$this->at}/notes", ['body' => 'x', 'listing' => 999])->assertSessionHasErrors('listing');
    $this->actingAs($this->mia)->get("{$this->at}?tab=notes")->assertInertia(fn ($page) => $page->where('tab', 'notes')->where('notes.0.by', 'Tom Hale')->where('notes.0.body', 'Ask about the roof')->where('notes.0.home', fn (string $home): bool => str_contains($home, 'Geelong')));

    // Who manages may invite, but not make others as strong as that.
    DB::table('saved_folder_people')->update(['level' => 'manage']);
    ($this->join)($this->eve, 'manage');
    $this->actingAs($this->tom)->put("{$this->at}/people/{$this->eve->id}", ['level' => 'view'])->assertForbidden();
    $this->delete("{$this->at}/people/{$this->eve->id}")->assertForbidden();
    $this->put("{$this->at}/access", ['how' => 'pause'])->assertNotFound();
    $this->actingAs($this->mia)->put("{$this->at}/people/{$this->eve->id}", ['level' => 'view'])->assertSessionHasNoErrors();
});

it('keeps a document locked, and private until it is shared', function (): void {
    ($this->join)($this->tom, 'add');
    ($this->paper)($this->mia, false)->assertSessionHasNoErrors();
    $file = FolderFile::query()->sole();
    expect(Storage::disk('local')->get($file->path))->not->toContain('SECRET')->and($file->name)->toBe('Building report.pdf');
    $this->actingAs($this->tom)->get("/saved/files/{$file->id}")->assertNotFound();
    $this->get($this->at)->assertInertia(fn ($page) => $page->has('files', 0));
    $this->put("/saved/files/{$file->id}", ['shared' => true])->assertNotFound();
    $this->actingAs($this->mia)->put("/saved/files/{$file->id}", ['shared' => true]);
    expect($this->actingAs($this->tom)->get("/saved/files/{$file->id}")->assertOk()->getContent())->toContain('SECRET');
    $this->actingAs($this->eve)->get("/saved/files/{$file->id}")->assertNotFound();
    $this->actingAs($this->mia)->post("{$this->at}/files", ['file' => UploadedFile::fake()->create('a.exe', 10), 'name' => 'A', 'tag' => 'general', 'shared' => false])->assertSessionHasErrors('file');

    // Private is private, also for somebody who manages the folder.
    $this->actingAs($this->mia)->put("/saved/files/{$file->id}", ['shared' => false])->assertSessionHasNoErrors();
    $this->put("{$this->at}/people/{$this->tom->id}", ['level' => 'manage'])->assertSessionHasNoErrors();
    $this->actingAs($this->tom)->get($this->at)->assertInertia(fn ($page) => $page->has('files', 0));
    $this->get("/saved/files/{$file->id}")->assertNotFound();
    $this->put("/saved/files/{$file->id}", ['shared' => true])->assertNotFound();
    $this->actingAs($this->mia);

    // The folder goes, and its papers with it, also from the disk.
    $this->delete($this->at)->assertRedirect('/saved');
    Storage::disk('local')->assertMissing($file->path);
});

it('closes for the others now, on a day, or for one person', function (): void {
    ($this->join)($this->tom, 'view');
    $sees = fn (): int => $this->actingAs($this->tom)->get($this->at)->status();
    $this->actingAs($this->mia)->put("{$this->at}/access", ['how' => 'pause']);
    expect($sees())->toBe(404);
    $this->get("/saved/join/{$this->folder->refresh()->token}")->assertNotFound();
    $this->actingAs($this->mia)->get($this->at)->assertOk();
    $this->put("{$this->at}/access", ['how' => 'until'])->assertSessionHasErrors('until');
    $this->put("{$this->at}/access", ['how' => 'until', 'until' => now()->addDay()->toIso8601String()])->assertSessionHasNoErrors();
    expect($sees())->toBe(200);
    $this->travel(2)->days();
    expect($sees())->toBe(404);
    $this->actingAs($this->mia)->put("{$this->at}/access", ['how' => 'open']);
    expect($sees())->toBe(200);
    $this->actingAs($this->mia)->put("{$this->at}/people/{$this->tom->id}", ['level' => 'view', 'ends' => now()->addHour()->toIso8601String()])->assertSessionHasNoErrors();
    $this->travel(2)->hours();
    expect($sees())->toBe(404);
    $this->actingAs($this->mia)->delete("{$this->at}/people")->assertSessionHasNoErrors();
    expect(DB::table('saved_folder_people')->count())->toBe(0);
});

it('shows an invitation inside SRE to who has this email, and to nobody else', function (): void {
    [$ann, $tom, $eve] = User::factory()->count(3)->create()->all();
    $folder = Folder::query()->create(['user_id' => $ann->id, 'name' => 'Weekend', 'token' => Str::random(32)]);
    DB::table('saved_folder_invites')->insert(['folder_id' => $folder->id, 'by_id' => $ann->id, 'name' => 'Tom', 'email' => Str::lower($tom->email), 'level' => 'add', 'token_hash' => hash('sha256', 'x'), 'expires_at' => now()->addDay(), 'created_at' => now()]);
    $invite = (int) DB::table('saved_folder_invites')->value('id');
    $this->actingAs($eve)->get('/saved')->assertInertia(fn ($page) => $page->where('invited', []));
    $this->post("/saved/invited/{$invite}")->assertStatus(410);
    // An email that nobody proved opens nothing.
    $tom->forceFill(['email_verified_at' => null])->save();
    expect(Invited::of($tom))->toBe([]);
    $tom->forceFill(['email_verified_at' => now()])->save();
    $this->actingAs($tom->refresh())->get('/saved')->assertInertia(fn ($page) => $page->where('invited.0.folder', 'Weekend')->where('invited.0.by', $ann->name));
    $this->post("/saved/invited/{$invite}")->assertRedirect("/saved/folders/{$folder->id}");
    $this->get("/saved/folders/{$folder->id}")->assertOk();
    $this->post("/saved/invited/{$invite}")->assertStatus(410);
});
