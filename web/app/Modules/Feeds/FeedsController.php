<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Admin: every CRM link, how fresh it is, and every file that came. */
final class FeedsController
{
    public function index(AgencyDirectory $directory): Response
    {
        $connections = Connection::query()->orderBy('id')->get();
        $names = $directory->names(array_values($connections->map(fn (Connection $one): int => $one->agency_id)->all()));
        $day = Item::query()->toBase()->where('created_at', '>=', now()->subDay())->selectRaw("connection_id, count(*) as total, count(*) filter (where status = 'failed') as failed")->groupBy('connection_id')->get()->keyBy('connection_id');
        $speed = Item::query()->toBase()->where('created_at', '>=', now()->subDay())->whereNotNull('done_at')->selectRaw('percentile_cont(0.95) within group (order by extract(epoch from done_at - created_at)) as seconds')->value('seconds');
        $hours = Item::query()->toBase()->where('created_at', '>=', now()->subHours(23)->startOfHour())->selectRaw("date_trunc('hour', created_at) as hour, count(*) as total")->groupBy('hour')->get()->mapWithKeys(fn ($row): array => [CarbonImmutable::parse($row->hour)->utc()->format('Y-m-d H') => (int) $row->total]);

        return Inertia::render('feeds/index', [
            'connections' => $connections->map(fn (Connection $one): array => [
                'id' => $one->id, 'agency' => $names[$one->agency_id] ?? '', 'crm' => Connection::CRMS[$one->crm] ?? $one->crm, 'code' => $one->code, 'on' => $one->is_on, 'receivedAt' => $one->last_received_at?->toIso8601String(),
                'day' => (int) ($day->get($one->id)->total ?? 0), 'failed' => (int) ($day->get($one->id)->failed ?? 0), 'quiet' => $one->is_on && ($one->last_received_at === null || $one->last_received_at->lt(now()->subDays(3))),
            ]),
            'messages' => Message::query()->latest('id')->limit(20)->get()->map(fn (Message $one): array => ['id' => $one->id, 'name' => $one->name ?? 'Sent by link', 'way' => $one->way, 'at' => $one->created_at->toIso8601String(), 'size' => $one->size, 'status' => $one->status, 'error' => $one->error, 'listings' => $one->listings]),
            'problems' => Item::query()->whereIn('status', ['failed', 'nobody', 'unknown'])->where('created_at', '>=', now()->subDays(7))->latest('id')->limit(20)->get()->map(fn (Item $one): array => ['id' => $one->id, 'code' => $one->code, 'externalId' => $one->external_id, 'status' => $one->status, 'error' => $one->error, 'at' => $one->created_at->toIso8601String()]),
            'agencies' => collect($directory->approved())->map(fn (string $name, int $id): array => ['value' => (string) $id, 'label' => $name])->values(), 'crms' => collect(Connection::CRMS)->map(fn (string $label, string $key): array => ['value' => $key, 'label' => $label])->values(),
            'seconds' => $speed === null ? null : (int) ceil((float) $speed), 'waiting' => Item::query()->where('status', 'waiting')->count(),
            'hours' => array_map(function (int $ago) use ($hours): array {
                $hour = now()->utc()->subHours($ago)->startOfHour();

                return ['at' => $hour->toIso8601String(), 'total' => $hours[$hour->format('Y-m-d H')] ?? 0];
            }, range(23, 0)),
            'link' => session('feed_link'),
        ]);
    }

    public function store(Request $request, AgencyDirectory $directory, Audit $audit): RedirectResponse
    {
        $input = $request->validate(['agency_id' => ['required', 'integer', Rule::in(array_keys($directory->approved()))], 'crm' => ['required', Rule::in(array_keys(Connection::CRMS))], 'code' => ['required', 'string', 'max:60', 'regex:/^\S+$/', 'unique:feed_connections,code']], ['code.unique' => 'This code already belongs to an agency.']);
        $token = Str::random(48);
        $connection = Connection::query()->create([...$input, 'token_hash' => hash('sha256', $token)]);
        $audit->record('feed.added', 'agency:'.$input['agency_id'], after: ['crm' => $input['crm'], 'code' => $input['code']]);

        // Files that came before the agency was set up are used now.
        Item::query()->where(['code' => $input['code'], 'status' => 'nobody'])->update(['connection_id' => $connection->id, 'status' => 'waiting']);
        RunLane::dispatch($connection->id);

        return back()->with('feed_link', url("/feeds/{$token}"));
    }

    public function update(Request $request, Audit $audit, int $id): RedirectResponse
    {
        $connection = Connection::query()->findOrFail($id);
        $input = $request->validate(['on' => ['sometimes', 'boolean'], 'new_link' => ['sometimes', 'accepted']]);

        if (isset($input['on'])) {
            $connection->update(['is_on' => $input['on']]);
            $audit->record('feed.switched', 'agency:'.$connection->agency_id, after: ['on' => (bool) $input['on']]);
            $input['on'] && RunLane::dispatch($connection->id);

            return back()->with('message', $input['on'] ? 'The feed is on.' : 'The feed is off.');
        }

        $token = Str::random(48);
        $connection->update(['token_hash' => hash('sha256', $token)]);
        $audit->record('feed.new-link', 'agency:'.$connection->agency_id);

        return back()->with('feed_link', url("/feeds/{$token}"));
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
