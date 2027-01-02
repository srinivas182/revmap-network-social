<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\Reply;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Records\Helper;
use App\Modules\Records\Photo;
use App\Modules\Records\Record;
use App\Modules\Records\Sorter;
use App\Platform\Features\Audience;
use App\Platform\Features\Features;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Storage::fake('local');
    Mail::fake();
    app(Features::class)->change('module.records', Audience::Everyone, 'test');
    app(Features::class)->change(Sorter::SWITCH, Audience::Everyone, 'test');
    $this->ann = User::factory()->create(['name' => 'Ann Owner']);
    $this->actingAs($this->ann)->post('/property-card', ['street_number' => '5', 'street' => 'Example Street', 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'category' => 'House', 'beds' => 3, 'baths' => 2]);
    $this->at = '/property-card/'.DB::table('property_cards')->value('id');
    $this->get($this->at)->assertOk();
    $this->home = Record::query()->sole();
    $this->room = fn (string $kind) => $this->home->rooms()->where('kind', $kind)->firstOrFail();
    $this->send = fn (string $at, array $more = []): string => $this->postJson("{$at}/photos", ['key' => (string) Str::uuid(), 'photo' => UploadedFile::fake()->image('a.jpg', 900, 600), ...$more])->assertOk()->json('photo.key');
    $this->ai = new class implements AiDesk
    {
        public ?string $says = null;

        /** @var list<string> */
        public array $heard = [];

        public function ask(User $user, ?int $agencyId, Task $task, string $rules, string $facts, int $words, ?Closure $isGood = null, array $pictures = []): Reply
        {
            throw new RuntimeException('Not here.');
        }

        public function free(Task $task, string $rules, string $facts, int $words, array $pictures = []): ?string
        {
            $this->heard[] = $rules.$facts;

            return $this->says;
        }

        public function offer(User $user, ?int $agencyId): array
        {
            return ['on' => true, 'left' => 1, 'costs' => []];
        }
    };
    app()->instance(AiDesk::class, $this->ai);
});

it('puts many photos into their rooms, and never tells AI a name or an address', function (): void {
    ($this->room)('Living')->update(['name' => 'Tom and Ann']);
    $keys = array_map(fn () => ($this->send)($this->at, ['kind' => 'loose']), range(1, 5));
    $this->get("{$this->at}/photos")->assertInertia(fn ($page) => $page->component('records/photos')->has('photos', 5)->where('photos.0.kind', 'loose')->where('canSort', true));
    $this->get($this->at)->assertInertia(fn ($page) => $page->where('loose', 5)->where('totals.photos', 0));
    $this->ai->says = 'Here: ["Kitchen", "Bedroom 2", "Pool", "Front of the home", "Other"]';
    $this->postJson("{$this->at}/sort", ['keys' => $keys])->assertOk()->assertJson(['placed' => 4]);
    $room = fn (int $at) => Photo::query()->where('key', $keys[$at])->sole();
    expect($room(0)->room_id)->toBe(($this->room)('Kitchen')->id)->and($room(0)->by_ai)->toBeTrue()->and($room(1)->room_id)->toBe($this->home->rooms()->where('name', 'Bedroom 2')->value('id'))
        // The home had no pool yet.
        ->and($room(2)->room_id)->toBe(($this->room)('Pool')->id)->and($room(3)->kind)->toBe('photo')->and($room(3)->room_id)->toBeNull()->and($room(4)->kind)->toBe('loose')
        ->and($this->ai->heard[0])->not->toContain('Tom and Ann')->not->toContain('Example')->not->toContain('Lara');
});

it('leaves the photos alone when AI says something else', function (string $says): void {
    $keys = [($this->send)($this->at, ['kind' => 'loose']), ($this->send)($this->at, ['kind' => 'loose'])];
    $this->ai->says = $says;
    $this->postJson("{$this->at}/sort", ['keys' => $keys])->assertOk()->assertJson(['placed' => 0]);
    expect(Photo::query()->where('kind', 'loose')->count())->toBe(2);
})->with(['too few' => '["Kitchen"]', 'not a list' => 'Sorry', 'a room that we did not name' => '["Dungeon", "Dungeon"]']);

it('lets the owner drag photos and rooms, and give names', function (): void {
    [$kitchen, $living] = [($this->room)('Kitchen'), ($this->room)('Living')];
    [$one, $two, $three] = array_map(fn () => Photo::query()->where('key', ($this->send)($this->at, ['room' => $kitchen->id]))->value('id'), range(1, 3));
    $this->put("{$this->at}/photos/{$three}", ['order' => [$three, $one, $two], 'name' => 'Stone bench'])->assertSessionHasNoErrors();
    expect($this->home->photos()->where('room_id', $kitchen->id)->pluck('id')->all())->toBe([$three, $one, $two])->and(Photo::query()->find($three)->name)->toBe('Stone bench');
    $this->put("{$this->at}/photos/{$one}", ['to' => (string) $living->id, 'order' => [$one]])->assertSessionHasNoErrors();
    $this->put("{$this->at}/photos/{$two}", ['to' => 'new', 'kind' => 'Wine room'])->assertSessionHasNoErrors();
    expect(Photo::query()->find($one)->room_id)->toBe($living->id)->and(Photo::query()->find($two)->room_id)->toBe(($this->room)('Wine room')->id);
    $order = $this->home->rooms()->pluck('id')->reverse()->values()->all();
    $this->put("{$this->at}/rooms", ['rooms' => $order])->assertSessionHasNoErrors();
    expect($this->home->rooms()->pluck('id')->all())->toBe($order);
    $this->get("{$this->at}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

    // Somebody else cannot.
    $this->actingAs(User::factory()->create());
    $this->get("{$this->at}/photos")->assertNotFound();
    $this->put("{$this->at}/photos/{$one}", ['to' => 'front'])->assertNotFound();
    $this->put("{$this->at}/rooms", ['rooms' => $order])->assertNotFound();
    $this->postJson("{$this->at}/sort", ['keys' => [(string) Str::uuid()]])->assertNotFound();
});

it('opens the whole home for a photographer, with every kind of room', function (): void {
    $mine = ($this->send)($this->at, ['kind' => 'loose']);
    $link = function (array $more): string {
        $this->actingAs($this->ann)->post("{$this->at}/helpers", ['name' => 'Tom', 'kind' => 'Photographer', 'days' => 7, 'rooms' => $this->home->rooms()->limit(1)->pluck('id')->all(), ...$more])->assertSessionHasNoErrors();
        auth()->logout();

        return '/property-card/help/'.Helper::query()->latest('id')->firstOrFail()->token;
    };
    $at = $link(['whole' => true, 'sorts' => true]);
    $this->get($at)->assertOk()->assertInertia(fn ($page) => $page->has('rooms', $this->home->rooms()->count())->where('canSort', true)->where('loose', [])->where('kinds.4.items.8', 'Pool'));
    [$one, $two] = [($this->send)($at), ($this->send)($at)];
    $this->ai->says = '["Kitchen", "Other"]';
    // The photo of the owner is not theirs to sort.
    $this->postJson("{$at}/sort", ['keys' => [$one, $two, $mine]])->assertJson(['placed' => 1]);
    $this->put("{$at}/photos/{$mine}", ['to' => 'front'])->assertNotFound();
    $this->put("{$at}/photos/{$two}", ['to' => 'new', 'kind' => 'Shed'])->assertSessionHasNoErrors();
    $this->post("{$at}/rooms", ['kind' => 'Tennis court'])->assertSessionHasNoErrors();
    $shed = Photo::query()->where('key', $two)->sole();
    expect($shed->room_id)->toBe(($this->room)('Shed')->id)->and($shed->is_new)->toBeTrue()->and($shed->by)->toBe('Tom')->and(Photo::query()->where('key', $mine)->value('kind'))->toBe('loose');
    $this->get($at)->assertInertia(fn ($page) => $page->where('rooms.'.($this->home->rooms()->count() - 1).'.title', 'Tennis court'));

    // Without that yes AI does not look, and a link for one room stays a link for one room.
    $at = $link(['whole' => true]);
    $this->postJson("{$at}/sort", ['keys' => [($this->send)($at)]])->assertForbidden();
    $at = $link([]);
    $this->get($at)->assertInertia(fn ($page) => $page->has('rooms', 1)->where('kinds', []));
    $this->postJson("{$at}/photos", ['key' => (string) Str::uuid(), 'photo' => UploadedFile::fake()->image('a.jpg')])->assertUnprocessable();
    $this->post("{$at}/rooms", ['kind' => 'Shed'])->assertForbidden();
});

it('takes only the name of the street', function (string $street, bool $isGood): void {
    $answer = $this->post('/property-card', ['street_number' => '7', 'street' => $street, 'suburb' => 'Lara', 'state' => 'VIC', 'postcode' => '3212', 'category' => 'House']);
    $isGood ? $answer->assertSessionHasNoErrors() : $answer->assertSessionHasErrors('street');
})->with([['Bay Road', true], ['1st Avenue', true], ['Lara Road', true], ['12 Bay Road', false], ['Bay Road, Lara', false], ['Bay Road Lara VIC 3212', false], ['Bay Road VIC', false]]);
