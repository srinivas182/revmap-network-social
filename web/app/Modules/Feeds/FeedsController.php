<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Admin: every CRM link, how fresh it is, and every file that came. */
final class FeedsController
{
    public function index(AgencyDirectory $directory, EagleAccount $eagle): Response
    {
        $connections = Connection::query()->orderBy('id')->get();
        $names = $directory->names(array_values($connections->map(fn (Connection $one): int => $one->agency_id)->all()));
        $people = User::query()->whereKey($connections->pluck('user_id')->filter())->pluck('name', 'id');
        $day = Item::query()->toBase()->where('created_at', '>=', now()->subDay())->selectRaw("connection_id, count(*) as total, count(*) filter (where status = 'failed') as failed")->groupBy('connection_id')->get()->keyBy('connection_id');
        $speed = Item::query()->toBase()->where('created_at', '>=', now()->subDay())->whereNotNull('done_at')->selectRaw('percentile_cont(0.95) within group (order by extract(epoch from done_at - created_at)) as seconds')->value('seconds');
        $hours = Item::query()->toBase()->where('created_at', '>=', now()->subHours(23)->startOfHour())->selectRaw("date_trunc('hour', created_at) as hour, count(*) as total")->groupBy('hour')->get()->mapWithKeys(fn ($row): array => [CarbonImmutable::parse($row->hour)->utc()->format('Y-m-d H') => (int) $row->total]);

        return Inertia::render('feeds/index', [
            'connections' => $connections->map(fn (Connection $one): array => [
                'id' => $one->id, 'agency' => $names[$one->agency_id] ?? '', 'crm' => $one->crm->label().($one->user_id === null ? '' : ', '.($people[$one->user_id] ?? 'an agent')), 'account' => $one->account, 'canCompare' => $one->crm === Crm::Eagle, 'compared' => $one->compared, 'alert' => $one->alert === null ? null : Watch::WORDS[$one->alert], 'toAsk' => $one->asked_at !== null && $one->ready_at === null, 'code' => $one->code, 'on' => $one->is_on, 'receivedAt' => $one->last_received_at?->toIso8601String(),
                'day' => (int) ($day->get($one->id)->total ?? 0), 'failed' => (int) ($day->get($one->id)->failed ?? 0),
            ]),
            'messages' => Message::query()->latest('id')->limit(20)->get()->map(fn (Message $one): array => ['id' => $one->id, 'name' => $one->name ?? 'Sent by link', 'way' => $one->way, 'at' => $one->created_at->toIso8601String(), 'size' => $one->size, 'status' => $one->status, 'error' => $one->error, 'listings' => $one->listings]),
            'problems' => Item::query()->whereIn('status', ['failed', 'nobody', 'unknown'])->where('created_at', '>=', now()->subDays(7))->latest('id')->limit(20)->get()->map(fn (Item $one): array => ['id' => $one->id, 'code' => $one->code, 'externalId' => $one->external_id, 'status' => $one->status, 'error' => $one->error, 'at' => $one->created_at->toIso8601String()]),
            'agencies' => collect($directory->approved())->map(fn (string $name, int $id): array => ['value' => (string) $id, 'label' => $name])->values(), 'crms' => array_map(fn (Crm $one): array => ['value' => $one->value, 'label' => $one->label()], Crm::cases()),
            'seconds' => $speed === null ? null : (int) ceil((float) $speed), 'waiting' => Item::query()->where('status', 'waiting')->count(),
            'hours' => array_map(function (int $ago) use ($hours): array {
                $hour = now()->utc()->subHours($ago)->startOfHour();

                return ['at' => $hour->toIso8601String(), 'total' => $hours[$hour->format('Y-m-d H')] ?? 0];
            }, range(23, 0)),
            'link' => session('feed_link'), 'wishes' => Wish::query()->toBase()->whereNull('told_at')->selectRaw('crm, count(*) as total')->groupBy('crm')->get()->map(fn (stdClass $row): array => ['crm' => Crm::from($row->crm)->label(), 'total' => (int) $row->total]),
            'eagleOn' => $eagle->isReady(),
        ]);
    }

    public function store(Request $request, AgencyDirectory $directory, Audit $audit): RedirectResponse
    {
        $input = $request->validate(['agency_id' => ['required', 'integer', Rule::in(array_keys($directory->approved()))], 'crm' => ['required', Rule::enum(Crm::class)], 'code' => ['nullable', 'string', 'max:60', 'regex:/^\S+$/', 'unique:feed_connections,code']], ['code.unique' => 'This code already belongs to an agency.']);
        $input['code'] ??= Connection::newCode();
        $connection = Connection::query()->create($input);
        $link = $connection->newLink();
        $audit->record('feed.added', 'agency:'.$input['agency_id'], after: ['crm' => $input['crm'], 'code' => $input['code']]);

        // Files that came before the agency was set up are used now.
        $early = Item::query()->where(['code' => $input['code'], 'status' => 'nobody'])->update(['connection_id' => $connection->id, 'status' => 'waiting']);
        $early > 0 && $connection->update(['first_received_at' => now(), 'last_received_at' => now()]);
        RunLane::dispatch($connection->id);

        return back()->with('feed_link', $link);
    }

    public function update(Request $request, Audit $audit, int $id): RedirectResponse
    {
        $connection = Connection::query()->findOrFail($id);
        $input = $request->validate(['on' => ['sometimes', 'boolean'], 'new_link' => ['sometimes', 'accepted'], 'ready' => ['sometimes', 'accepted'], 'account' => ['sometimes', 'nullable', 'string', 'max:60', 'regex:/^[\w-]+$/']]);

        if (isset($input['ready'])) {
            $connection->update(['ready_at' => now()]);
            $audit->record('feed.ready', 'agency:'.$connection->agency_id);

            return back()->with('message', 'Done. The agency sees that its CRM is ready.');
        }

        if (array_key_exists('account', $input)) {
            $connection->update(['account' => $input['account'], 'compared' => null]);
            $audit->record('feed.account', 'agency:'.$connection->agency_id, after: ['account' => $input['account']]);
            CompareHomes::possible($connection, app(EagleAccount::class)) && CompareHomes::dispatch($connection->id);

            return back()->with('message', 'Saved. We compare homes every night.');
        }

        if (isset($input['on'])) {
            $input['on'] ? $connection->resume() : $connection->pause('sre');
            $audit->record('feed.switched', 'agency:'.$connection->agency_id, after: ['on' => (bool) $input['on']]);

            return back()->with('message', $input['on'] ? 'The feed is on.' : 'The feed is off.');
        }

        $link = $connection->newLink();
        $audit->record('feed.new-link', 'agency:'.$connection->agency_id);

        return back()->with('feed_link', $link);
    }

    public function upload(Request $request, Inbox $inbox): RedirectResponse
    {
        $file = $request->validate(['file' => ['required', 'file', 'extensions:xml', 'max:51200']])['file'];
        $inbox->take((string) $file->get(), 'by-hand', $file->getClientOriginalName());

        return back()->with('message', 'Received. The result shows in a few seconds.');
    }

    public function again(int $id): RedirectResponse
    {
        $item = Item::query()->where('status', 'failed')->findOrFail($id);
        $item->update(['status' => 'waiting', 'tries' => 0]);
        RunLane::dispatch((int) $item->connection_id);

        return back()->with('message', 'Trying again.');
    }

    public function download(string $id): HttpResponse
    {
        $message = Message::query()->findOrFail($id);

        return response((string) gzdecode((string) Storage::disk('local')->get($message->path)), 200, ['Content-Type' => 'application/octet-stream', 'Content-Disposition' => "attachment; filename=\"{$message->id}.xml\"", 'Cache-Control' => 'private, no-store']);
    }
}
