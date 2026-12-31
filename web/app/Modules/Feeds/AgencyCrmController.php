<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Models\User;
use App\Modules\Inspections\Contracts\Calendars;
use App\Modules\Listings\Contracts\AgencyListings;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Platform\Audit\Audit;
use App\Platform\Features\Features;
use App\Platform\Net\OutsideFile;
use App\Platform\Net\RefusedFile;
use App\Platform\Roles\CurrentRole;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

/** The agency's own page: connect a CRM, answer its questions, and see that all is well. */
final class AgencyCrmController
{
    public function __construct(private readonly CurrentRole $current, private readonly Features $features, private readonly Desk $desk, private readonly Caution $caution) {}

    public function index(#[CurrentUser] User $user, AgencyListings $listings, Answers $answers, Soldly $soldly, Box $box, Calendars $calendars): Response
    {
        if ($this->desk->isAlone()) {
            return Inertia::render('feeds/alone');
        }

        $agency = $this->desk->agency();
        // An agent sees the agency's link and their own, not those of colleagues.
        $connections = Connection::query()->where('agency_id', $agency)->where(fn ($any) => $any->whereNull('paused_by')->orWhere('paused_by', '!=', 'replaced'))->when(! $this->desk->runsAgency(), fn ($query) => $query->where(fn ($any) => $any->whereNull('user_id')->orWhere('user_id', $user->id)))->orderByDesc('is_on')->latest('id')->get();
        $ids = $connections->pluck('id');
        $accounts = SoldlyAccount::query()->whereIn('connection_id', $ids)->get()->keyBy('connection_id');
        $people = User::query()->whereKey($connections->pluck('user_id')->filter())->pluck('name', 'id');
        $homesBy = $connections->isEmpty() ? [] : $listings->bySource($agency);
        $files = Message::query()->whereIn('connection_id', $ids)->where('way', 'by-hand')->withCount(['items as homes' => fn ($query) => $query->whereNotNull('connection_id')])->latest('id')->limit(5)->get();
        $busy = Item::query()->toBase()->whereIn('connection_id', $ids)->where('created_at', '>', now()->subDays(7))->selectRaw("connection_id, count(*) filter (where status = 'waiting') as waiting, count(*) filter (where status = 'failed') as failed")->groupBy('connection_id')->get()->keyBy('connection_id');
        $days = Item::query()->toBase()->whereIn('connection_id', $ids)->whereIn('status', ['new', 'changed'])->where('created_at', '>', now()->subDays(13)->startOfDay())->selectRaw('created_at::date as day, count(*) as total')->groupBy('day')->pluck('total', 'day');
        $homes = DB::table('feed_question_listings')->join('feed_questions', 'feed_questions.id', '=', 'question_id')->whereIn('connection_id', $ids)->selectRaw('question_id, count(*) as total')->groupBy('question_id')->pluck('total', 'question_id');
        $questions = Question::query()->whereIn('connection_id', $ids)->whereIn('id', $homes->keys())->orderByRaw('answer is not null')->orderBy('id')->limit(100)->get();

        $button = $soldly->isReady() && $this->features->enabled('feeds.soldly-connect', $user);

        return Inertia::render('feeds/crm', [
            'files' => $files->map(fn (Message $one): array => ['id' => $one->id, 'name' => $one->name ?? 'File', 'at' => $one->created_at->toIso8601String(), 'status' => $one->status, 'homes' => (int) $one->getAttribute('homes'), 'error' => $one->error]),
            'crms' => array_map(fn (Crm $one): array => ['key' => $one->value, 'label' => $one->label(), 'button' => $one === Crm::Soldly && $button, 'had' => $connections->contains(fn (Connection $link): bool => $link->crm === $one && $link->user_id === $this->desk->owner($user)), 'open' => $this->features->enabled($one->switch(), $user)], Crm::cases()),
            'wishes' => Wish::query()->where('agency_id', $agency)->whereNull('told_at')->pluck('crm')->map(fn (Crm $one): string => $one->value),
            'connections' => $connections->map(fn (Connection $one): array => [
                'id' => $one->id, 'crm' => $one->label(), 'code' => $one->code, 'on' => $one->is_on, 'steps' => $one->crm->steps($one->code),
                'link' => $this->desk->isMine($one, $user) && $one->crm === Crm::Other ? $one->link() : null,
                'mine' => $this->desk->isMine($one, $user), 'person' => $one->user_id === null ? null : ($people[$one->user_id] ?? null), 'open' => $this->features->enabled($one->crm->switch(), $user), 'pausedByUs' => ! $one->is_on && $one->paused_by !== 'agency', 'homes' => $homesBy[$one->source()] ?? 0,
                'givesAddress' => $one->crm->givesAddress(), 'collectsFrom' => $one->collectsFrom(),
                // Never the password. The person who changes the server types it again.
                'ftp' => $one->ftp === null || ! $this->desk->isMine($one, $user) ? null : Arr::only($one->ftp, ['way', 'host', 'port', 'user', 'folder']), 'box' => $one->box_user === null || ! $this->desk->isMine($one, $user) ? null : ['user' => $one->box_user, 'password' => session('box.id') === $one->id ? session('box.password') : null, 'loginAt' => $one->box_login_at?->toIso8601String()], 'takesFtp' => $one->crm !== Crm::Soldly, 'problem' => $one->collect_problem, 'soldly' => ($account = $accounts->get($one->id)) === null ? null : ['state' => $account->state, 'name' => $account->name, 'goodAt' => $account->good_at?->toIso8601String(), 'nextAt' => $account->state === 'trouble' ? $account->next_at->toIso8601String() : null, 'canReconnect' => $button], 'message' => $one->crm->message($one->code, (string) $this->current->get()?->agencyName),
                'held' => $this->desk->isMine($one, $user) ? $this->caution->held($one) : [], 'startedAt' => $one->created_at->toIso8601String(), 'firstAt' => $one->first_received_at?->toIso8601String(), 'lastAt' => $one->last_received_at?->toIso8601String(),
                'asked' => $one->asked_at !== null, 'ready' => $one->ready_at !== null, 'quiet' => $one->alert === 'quiet',
                // An agency is never shown a technical error. We already know, and we fix it.
                'fixing' => (int) ($busy->get($one->id)->failed ?? 0), 'waiting' => (int) ($busy->get($one->id)->waiting ?? 0),
                'compared' => ($one->compared['state'] ?? null) === 'done' ? $one->compared : null,
            ]),
            'server' => $box->host(), 'ports' => $box->ports(), 'calendar' => $calendars->of($user),
            // The same person or word in two files or two CRMs is one question.
            'questions' => $questions->groupBy(fn (Question $one): string => "{$one->kind}|{$one->key}|{$one->answer}")->map(fn ($same): array => ['id' => ($one = $same->firstOrFail())->id, 'words' => $one->words(), 'answer' => $one->answer, 'homes' => (int) $same->sum(fn (Question $each): int => (int) $homes[$each->id]), 'choices' => collect($answers->choices($one, $agency))->map(fn (string $label, string|int $value): array => ['value' => (string) $value, 'label' => $label])->values()])->values(),
            'live' => $connections->isEmpty() ? 0 : count($listings->active($agency)),
            'needing' => $connections->isEmpty() ? [] : $listings->needing($agency),
            'days' => array_map(fn (int $ago): array => ['at' => $day = now()->subDays($ago)->toDateString(), 'total' => (int) ($days[$day] ?? 0)], range(13, 0)),
            'mayManage' => $this->desk->mayManage($user), 'runsAgency' => $this->desk->runsAgency(), 'mayConnect' => $this->desk->mayManage($user) && ($this->current->get()->approved ?? false), 'canEmail' => app(Messenger::class)->canEmail(),
        ]);
    }

    /** The agency says if many changes at once are right. */
    public function decide(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->desk->mine($id, $user);
        abort_if($connection->held_at === null, 404);
        $isRight = (bool) $request->validate(['right' => ['required', 'boolean']])['right'];
        $total = $this->caution->decide($connection, $isRight);
        $audit->record($isRight ? 'feed.held-agreed' : 'feed.held-refused', "agency:{$connection->agency_id}", after: ['homes' => $total, 'crm' => $connection->crm->value]);

        return back()->with('message', $isRight ? 'Thank you. The changes go on now.' : 'Your homes stay as they are. Make a new FTP password now, and tell your CRM company.');
    }

    public function store(#[CurrentUser] User $user, Request $request, Audit $audit): RedirectResponse
    {
        abort_unless($this->desk->mayManage($user), 403);
        $input = $request->validate(['crm' => ['required', Rule::enum(Crm::class)], 'by_file' => ['sometimes', 'boolean'], 'name' => ['nullable', 'string', 'min:2', 'max:60', 'regex:/^[^<>:\/]+$/u']], ['name.regex' => 'Type only the name of the CRM.']);
        $crm = Crm::from($input['crm']);
        $isOpen = $this->features->enabled($crm->switch(), $user);
        // A file made in the CRM always works, even before that company has added us.
        abort_unless($isOpen || $request->boolean('by_file'), 422, 'This CRM is not open yet.');

        $id = DB::transaction(function () use ($crm, $audit, $user, $isOpen, $input): int {
            // Two presses must not make two links.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["feeds.connect.{$this->desk->agency()}"]);

            $owner = $this->desk->owner($user);

            $connection = Connection::query()->where(['agency_id' => $this->desk->agency(), 'crm' => $crm->value, 'user_id' => $owner])->first();

            if ($connection === null) {
                $connection = Connection::query()->create(['agency_id' => $this->desk->agency(), 'user_id' => $owner, 'crm' => $crm, 'named' => $crm === Crm::Other ? ($input['name'] ?? null) : null, 'code' => Connection::newCode(), 'asked_at' => $crm->weAsk() && $isOpen ? now() : null]);
                $connection->newLink();
                $audit->record('feed.added', 'agency:'.$this->desk->agency(), after: ['crm' => $crm->value, 'code' => $connection->code, 'by' => $owner === null ? 'agency' : 'agent']);
                // They hear from us when the real link opens.
                $isOpen || Wish::query()->updateOrCreate(['agency_id' => $this->desk->agency(), 'crm' => $crm], ['user_id' => $user->id, 'told_at' => null]);
            }

            return $connection->id;
        });

        return redirect("/crm?step={$id}");
    }

    /** The agency gives us an address. We try it at once, so a wrong one is noticed now and not tomorrow. */
    public function address(#[CurrentUser] User $user, Request $request, OutsideFile $files, ReaXml $reader, Inbox $inbox, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->desk->mine($id, $user);
        abort_unless($connection->crm->givesAddress() && SoldlyAccount::query()->whereKey($connection->id)->doesntExist(), 422);
        $address = $request->validate(['address' => ['required', 'string', 'url:https', 'max:1000']], ['address.url' => 'The address must start with https://'])['address'];

        $body = '';

        try {
            $body = $files->fetch($address, Inbox::MOST_BYTES);
            // A new agency can have an address before its first home.
            $total = str_contains($body, '<propertyList') && ! str_contains($body, '<uniqueID') ? 0 : count($reader->read($body));
        } catch (Throwable $problem) {
            throw ValidationException::withMessages(['address' => match (true) {
                $problem instanceof RefusedFile => 'We could not open this address. Please copy it again.',
                $body !== '' => 'This address does not give a ReaXML file. Please choose REAXML in your CRM.',
                default => 'This address did not answer. Please check it and try again.',
            }]);
        }

        $connection->update(['collect_from' => $address, 'ftp' => null, 'collected_hash' => null]);
        Collect::keep($connection, $body, $inbox);
        $audit->record('feed.address', 'agency:'.$this->desk->agency(), after: ['crm' => $connection->crm->value, 'from' => parse_url($address, PHP_URL_HOST)]);

        return back()->with('message', $total === 0 ? 'It works. There are no homes in it yet. We look again every 15 minutes.' : "It works. {$total} ".Str::plural('home', $total).' found. We look again every 15 minutes.');
    }

    /** The FTP folder where the CRM leaves its files. "Test" tries it all and saves nothing. */
    public function ftp(#[CurrentUser] User $user, Request $request, RemoteFolder $folder, ReaXml $reader, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->desk->mine($id, $user);
        abort_if($connection->crm === Crm::Soldly, 422);
        $input = $request->validate([
            'way' => ['required', Rule::in(array_keys(FtpLogin::WAYS))], 'host' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i'], 'port' => ['required', 'integer', 'min:21', 'max:65535', Rule::notIn([25, 80, 443, 587])],
            'user' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1f]/'], 'password' => [Rule::requiredIf($connection->ftp === null), 'nullable', 'string', 'max:200', 'not_regex:/[\x00-\x1f]/'], 'folder' => ['nullable', 'string', 'max:200', 'not_regex:/[\x00-\x1f\\\\]|\.\./'], 'save' => ['required', 'boolean'],
        ], ['host.regex' => 'Only the server name, such as ftp.yourcrm.com.au', 'password.required' => 'Type the FTP password.']);
        $old = $connection->ftp;

        // A saved password goes only to the server it was given for.
        if (! filled($input['password'] ?? null) && ($old === null || $old['host'] !== $input['host'] || $old['port'] !== (int) $input['port'] || $old['way'] !== $input['way'] || $old['user'] !== $input['user'])) {
            throw ValidationException::withMessages(['password' => 'The server is new, so please type the password again.']);
        }

        $login = new FtpLogin($input['way'], Str::lower($input['host']), (int) $input['port'], $input['user'], (string) (filled($input['password'] ?? null) ? $input['password'] : $old['password'] ?? ''), (string) ($input['folder'] ?? ''));

        try {
            $files = $folder->files($login);
            $homes = $files === [] ? 0 : count($reader->read($folder->read($login, $files[array_key_last($files)]['name'])));
        } catch (FtpProblem $problem) {
            throw ValidationException::withMessages([$problem->field => $problem->getMessage()]);
        } catch (RuntimeException) {
            throw ValidationException::withMessages(['folder' => 'The newest file in this folder is not a ReaXML file. Check the folder.']);
        }

        $found = count($files) === 0 ? 'There are no files in this folder yet.' : number_format(count($files)).' '.Str::plural('file', count($files))." found, with {$homes} ".Str::plural('home', $homes).' in the newest one.';

        if (! $request->boolean('save')) {
            return back()->with('message', "The connection works. {$found}");
        }

        DB::transaction(function () use ($connection, $login, $folder, $audit, $old): void {
            // Another folder can have files with the same names.
            $old !== null && ($old['host'] !== $login->host || $old['folder'] !== $login->folder) && DB::table('feed_ftp_files')->where('connection_id', $connection->id)->delete();
            $connection->update(['ftp' => $login->toArray($folder->print($login)), 'box_user' => null, 'box_password' => null, 'collect_from' => null, 'collect_problem' => null, 'collect_fails' => 0]);
            $audit->record('feed.ftp', 'agency:'.$this->desk->agency(), $old === null ? null : ['server' => $old['host'], 'folder' => $old['folder']], ['crm' => $connection->crm->value, 'server' => $login->host, 'folder' => $login->folder]);
        });
        $connection->is_on && Collect::dispatch($connection->id);

        return back()->with('message', "Saved. {$found} We look again every 15 minutes.");
    }

    /** An account on our own FTP server, for a CRM that sends its files. Pressed again, it gives a new password. */
    public function box(#[CurrentUser] User $user, Box $box, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->desk->mine($id, $user);
        abort_if($connection->crm === Crm::Soldly || $box->host() === null || ! $connection->is_on, 422);
        $isNew = $connection->box_user === null;
        $password = $box->open($connection);
        $audit->record($isNew ? 'feed.box' : 'feed.box-password', 'agency:'.$this->desk->agency(), after: ['crm' => $connection->crm->value, 'user' => $connection->box_user]);

        return back()->with('box', ['id' => $connection->id, 'password' => $password]);
    }

    public function upload(#[CurrentUser] User $user, Request $request, Inbox $inbox, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->desk->mine($id, $user);
        abort_unless($connection->is_on, 422, 'Start this CRM again first.');
        $rule = ['file', 'extensions:xml', 'max:51200'];
        $input = $request->validate(['file' => ['required_without:files', ...$rule], 'files' => ['array', 'max:20'], 'files.*' => $rule], ['file.extensions' => 'Choose a file that ends in .xml', 'files.*.extensions' => 'Every file must end in .xml', 'files.max' => 'Add 20 files at a time.', 'required_without' => 'Choose a file.']);
        $all = array_values($input['files'] ?? [$input['file']]);
        $bodies = array_map(fn (UploadedFile $file): string => (string) $file->get(), $all);

        foreach ($all as $at => $file) {
            if (trim($bodies[$at]) === '') {
                throw ValidationException::withMessages(['file' => count($all) === 1 ? 'This file is empty.' : "{$file->getClientOriginalName()} is empty. Take it out and try again."]);
            }
        }

        foreach ($all as $at => $file) {
            $inbox->take($bodies[$at], 'by-hand', $file->getClientOriginalName(), $connection);
        }

        $audit->record('feed.file', 'agency:'.$this->desk->agency(), after: ['crm' => $connection->crm->value]);

        return back()->with('message', count($all) === 1 ? 'We have your file. The homes appear in a moment.' : 'We have your '.count($all).' files. The homes appear in a moment.');
    }

    /** Pausing one CRM is also how an agency moves to another: its homes then follow the new one. */
    public function switch(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->desk->mine($id, $user);
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        abort_if($on && $connection->paused_by !== 'agency' && ! $connection->is_on, 422, 'We paused this one. Please contact us.');

        if ($on !== $connection->is_on) {
            $on ? $connection->resume() : $connection->pause('agency');
            $audit->record('feed.switched', 'agency:'.$this->desk->agency(), after: ['on' => $on, 'crm' => $connection->crm->value, 'by' => 'agency']);
        }

        return back()->with('message', $on ? "{$connection->label()} is on again." : "{$connection->label()} is paused. Its homes stay as they are.");
    }

    /** Only before the first listing. After that, pausing keeps the history of each home. */
    public function destroy(#[CurrentUser] User $user, Audit $audit, int $id): RedirectResponse
    {
        $connection = $this->desk->mine($id, $user);
        abort_if(SoldlyAccount::query()->whereKey($connection->id)->exists(), 422, 'Disconnect Soldly instead.');
        abort_if($connection->first_received_at !== null, 422, 'Homes have already come from it. Pause it instead.');
        $connection->delete();
        $audit->record('feed.removed', 'agency:'.$this->desk->agency(), before: ['crm' => $connection->crm->value, 'code' => $connection->code]);

        return redirect('/crm');
    }

    public function wish(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        abort_unless($this->desk->mayManage($user), 403);
        $crm = $request->validate(['crm' => ['required', Rule::enum(Crm::class)]])['crm'];
        Wish::query()->updateOrCreate(['agency_id' => $this->desk->agency(), 'crm' => $crm], ['user_id' => $user->id, 'told_at' => null]);

        return back()->with('message', 'We will email you the moment it is ready.');
    }

    public function email(#[CurrentUser] User $user, Request $request, Messenger $messenger, Audit $audit, Box $box, int $id): RedirectResponse
    {
        $connection = $this->desk->mine($id, $user);
        $input = $request->validate(['email' => ['required', 'email:rfc,filter', 'max:255']]);
        $agency = (string) $this->current->get()?->agencyName;
        $steps = array_map(fn (string $step, int $index): string => ($index + 1).'. '.$step, $steps = $connection->crm->steps($connection->code), array_keys($steps));
        $link = $connection->crm === Crm::Other && $connection->link() !== null ? ["Private link: {$connection->link()}"] : [];

        // Never the password: an email can be read by others, and stays for years.
        $ftp = $connection->box_user === null || $box->host() === null ? [] : ['The FTP details:', "Server: {$box->host()}", "Port: {$box->ports()['ftp']} for FTP, or {$box->ports()['sftp']} for SFTP", "User name: {$connection->box_user}", 'Folder: /', "Password: {$user->name} gives it to you by phone."];

        $messenger->email($input['email'], new Letter("Connect {$agency} to Social Real Estate", "Connect {$connection->label()}", 'there', ["{$user->name} at {$agency} asked us to send you these steps.", ...$steps, ...$link, ...$ftp], note: 'Please keep the code and any link inside your agency.', key: 'feeds.steps'));
        $audit->record('feed.steps-emailed', 'agency:'.$this->desk->agency(), after: ['crm' => $connection->crm->value]);

        return back()->with('message', $ftp === [] ? "We sent the steps to {$input['email']}." : "We sent the steps and the FTP details to {$input['email']}. Give the password by phone.");
    }

    public function check(#[CurrentUser] User $user, EagleAccount $eagle, int $id): RedirectResponse
    {
        $connection = $this->desk->find($id, $user);
        $again = Item::query()->where(['connection_id' => $connection->id, 'status' => 'failed'])->where('created_at', '>', now()->subDays(7))->update(['status' => 'waiting', 'tries' => 0]);
        $waiting = Item::query()->where(['connection_id' => $connection->id, 'status' => 'waiting'])->count();
        RunLane::dispatch($connection->id);
        $connection->look();
        CompareHomes::possible($connection, $eagle) && CompareHomes::dispatch($connection->id);

        return back()->with('message', match (true) {
            $again > 0 => "We are trying {$again} ".Str::plural('update', $again).' again now.',
            $waiting > 0 => "{$waiting} ".Str::plural('update', $waiting).' on the way. This takes a moment.',
            $connection->isCollected(), $connection->crm === Crm::Soldly => 'We are looking for changes now.',
            default => 'Everything your CRM sent is here.',
        });
    }

    public function answer(#[CurrentUser] User $user, Request $request, Answers $answers, int $id): RedirectResponse
    {
        $question = Question::query()->whereIn('connection_id', Connection::query()->select('id')->where('agency_id', $this->desk->agency()))->findOrFail($id);
        $choices = array_map(strval(...), array_keys($answers->choices($question, $this->desk->agency())));
        $answer = $request->validate(['answer' => ['required', 'string', Rule::in($choices)]])['answer'];
        $homes = $answers->answer($question, $this->desk->find($question->connection_id, $user), $answer, $user);
        // The same question from another file or CRM that this person may see gets the same answer.
        $others = Connection::query()->where('agency_id', $this->desk->agency())->when(! $this->desk->runsAgency(), fn ($query) => $query->where(fn ($any) => $any->whereNull('user_id')->orWhere('user_id', $user->id)))->get()->keyBy('id');

        foreach (Question::query()->whereIn('connection_id', $others->keys())->where($question->only(['kind', 'key']))->whereKeyNot($id)->get() as $same) {
            $homes += $answers->answer($same, $others->get($same->connection_id) ?? $this->desk->find($same->connection_id, $user), $answer, $user);
        }

        return back()->with('message', "Thank you. We fixed {$homes} ".Str::plural('home', $homes).' and will remember it.');
    }
}
