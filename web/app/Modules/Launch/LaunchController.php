<?php

declare(strict_types=1);

namespace App\Modules\Launch;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use App\Platform\Features\Audience;
use App\Platform\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final readonly class LaunchController
{
    public function __construct(private Audit $audit) {}

    public function index(Board $board, Settings $settings): Response
    {
        $day = (string) $settings->get('launch.day');

        return Inertia::render('launch/index', ['lines' => $board->lines(), 'day' => $day === '' ? null : $day, 'daysLeft' => $day === '' ? null : (int) CarbonImmutable::parse(Pilot::today())->diffInDays(CarbonImmutable::parse($day), false)]);
    }

    public function tick(#[CurrentUser] User $user, Request $request, string $key): RedirectResponse
    {
        abort_unless(isset(Board::TICKS[$key]), 404);
        $input = $request->validate(['done' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300']]);

        if ($input['done']) {
            DB::table('launch_ticks')->upsert(['key' => $key, 'done_by' => $user->id, 'note' => $input['note'] ?? null, 'done_at' => now()], ['key'], ['done_by', 'note', 'done_at']);
        } else {
            DB::table('launch_ticks')->where('key', $key)->delete();
        }

        $this->audit->record($input['done'] ? 'launch.step-done' : 'launch.step-open', $key, reason: $input['note'] ?? null);

        return back();
    }

    public function day(Request $request, Settings $settings): RedirectResponse
    {
        $input = $request->validate(['day' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today']]);
        $settings->set('launch.day', $input['day'] ?? '', 'Chosen on the launch page');

        return back()->with('message', isset($input['day']) ? 'The day is set.' : 'No day is set now.');
    }

    public function waves(Waves $waves, Board $board): Response
    {
        return Inertia::render('launch/waves', ['waves' => $waves->view(), 'must' => $board->mustOpen()]);
    }

    public function open(Request $request, Waves $waves, Board $board, string $wave): RedirectResponse
    {
        abort_unless(Waves::ALL[$wave]['together'] ?? false, 404);
        $to = Audience::from($request->validate(['to' => ['required', Rule::in(['off', 'pilot', 'everyone'])]])['to']);
        // Opening the site for everyone too early must be a choice, never a slip.
        $early = $to === Audience::Everyone && $wave !== 'safety' && $board->mustOpen() > 0;
        $reason = $request->validate(['reason' => [$early || $to === Audience::Off ? 'required' : 'nullable', 'string', 'min:5', 'max:300']], ['reason.required' => $early ? 'Some needed things are still open. Say why it opens now.' : 'Say why it closes.'])['reason'] ?? 'Opened on the launch page';
        $changed = $to === Audience::Off ? $waves->close($wave, $reason) : $waves->open($wave, $to, $reason);

        return back()->with('message', $changed === 0 ? 'Nothing had to change.' : ($changed === 1 ? '1 switch changed.' : "{$changed} switches changed."));
    }

    public function move(OldSite $old, OldLinks $links, Messenger $messenger): Response
    {
        $line = fn (stdClass $one): array => ['id' => $one->id, 'real' => (bool) $one->is_real, 'ok' => (bool) $one->ok, 'counts' => json_decode($one->counts, true), 'problems' => json_decode($one->problems, true), 'samples' => json_decode($one->samples, true), 'at' => CarbonImmutable::parse($one->created_at)->toIso8601String()];
        $people = DB::table('moved')->where('kind', 'person');

        return Inertia::render('launch/move', [
            'connected' => $old->isThere(), 'runs' => DB::table('launch_moves')->latest('id')->limit(10)->get()->map($line), 'links' => ['all' => DB::table('old_links')->count(), 'uses' => (int) DB::table('old_links')->sum('uses'), 'top' => DB::table('old_links')->where('uses', '>', 0)->orderByDesc('uses')->limit(8)->get(['path', 'uses'])->map(fn (stdClass $one): array => ['label' => $one->path, 'value' => (int) $one->uses])],
            'people' => ['all' => (clone $people)->count(), 'told' => (clone $people)->whereNotNull('told_at')->count()], 'canEmail' => $messenger->canEmail(),
        ]);
    }

    public function tell(): RedirectResponse
    {
        TellMoved::dispatch();
        $this->audit->record('launch.told-members', 'old-site');

        return back()->with('message', 'The emails go out now, a few at a time.');
    }

    public function pilot(Pilot $pilot, AgencyDirectory $directory, Settings $settings): Response
    {
        $agencies = $pilot->agencies();

        return Inertia::render('launch/pilot', [
            'agencies' => $agencies, 'need' => (int) $settings->get('launch.pilot-agencies'), 'needDays' => (int) $settings->get('launch.pilot-days'), 'choices' => array_diff_key($directory->approved(), array_flip(array_column($agencies, 'id'))),
            'days' => PilotDay::query()->with('user:id,name')->latest('day')->latest('id')->limit(60)->get()->map(fn (PilotDay $one): array => ['id' => $one->id, 'agency' => $one->agency_id, 'day' => $one->day->toDateString(), 'who' => $one->user->name, 'mood' => $one->mood, 'words' => $one->words, 'answer' => $one->answer, 'before' => $one->before ?? []]),
        ]);
    }

    public function addAgency(Request $request, Pilot $pilot, AgencyDirectory $directory): RedirectResponse
    {
        $input = $request->validate(['agency' => ['required', 'integer'], 'from' => ['required', 'date_format:Y-m-d']], ['agency.required' => 'Choose an agency.']);
        abort_unless(isset($directory->approved()[(int) $input['agency']]), 422);
        $pilot->add((int) $input['agency'], (string) $input['from']);

        return back()->with('message', 'They are in the pilot. Everyone who works there got an alert and an email, and finds the pilot page on their dashboard.');
    }

    public function endAgency(Pilot $pilot, int $id): RedirectResponse
    {
        $pilot->end($id);

        return back()->with('message', 'They left the pilot.');
    }

    public function answer(#[CurrentUser] User $user, Request $request, Notifier $notifier, int $id): RedirectResponse
    {
        $day = PilotDay::query()->with('user')->findOrFail($id);
        $words = $request->validate(['answer' => ['required', 'string', 'max:1000']])['answer'];
        $day->update(['answer' => $words, 'answered_by' => $user->id, 'answered_at' => now()]);
        $notifier->tell($day->user, new Alert(AlertKind::Support, "pilot.{$day->id}.".substr(sha1((string) $words), 0, 8), 'SRE answered you', (string) $words, '/pilot'));

        return back()->with('message', "{$day->user->firstName()} gets your answer.");
    }
}
