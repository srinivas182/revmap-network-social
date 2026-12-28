<?php

declare(strict_types=1);

namespace App\Modules\Listings;

use App\Models\User;
use App\Modules\Listings\Contracts\Kind;
use App\Modules\People\Contracts\AgencyDirectory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class AdminListingsController
{
    public function __invoke(Request $request, AgencyDirectory $directory): Response
    {
        $status = Status::tryFrom((string) $request->string('show'));
        $search = trim((string) $request->string('search')->limit(80, ''));
        $kind = Kind::tryFrom((string) $request->string('kind'));
        $for = in_array($request->query('for'), ['sale', 'rent'], true) ? (string) $request->query('for') : null;
        $agent = $request->integer('agent') ?: null;
        // The pages have numbers, so someone can go to the last one.
        $page = Listing::query()->with('agent:id,name')->withCount(['media as photos' => fn ($media) => $media->where('status', 'ready')])
            ->when($status !== null, fn ($query) => $query->where('status', $status?->value))
            ->when($kind !== null, fn ($query) => $query->where('kind', $kind?->value))->when($for !== null, fn ($query) => $query->where('is_rental', $for === 'rent'))->when($agent !== null, fn ($query) => $query->where('agent_id', $agent))
            ->when($search !== '', fn ($query) => $query->matching($search))->latest('id')->paginate(30)->withQueryString();
        $names = $directory->names(array_values(array_unique(array_filter(array_column($page->items(), 'agency_id')))));
        $counts = Listing::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('listings/admin', [
            'search' => $search, 'show' => $status?->value,
            'listings' => array_map(fn (Listing $one): array => [
                'id' => $one->id, 'address' => $one->address(), 'agency' => $names[$one->agency_id] ?? null, 'agent' => $one->agent->name ?? $one->crm_agent['name'] ?? null, 'status' => $one->status->value, 'statusLabel' => $one->status->label(),
                'price' => $one->priceLabel(), 'photos' => (int) $one->getAttribute('photos'), 'fromCrm' => $one->fromCrm(), 'held' => $one->held_why, 'changedAt' => $one->updated_at->toIso8601String(),
            ], $page->items()),
            'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'found' => $page->total(), 'kind' => $kind?->value, 'for' => $for, 'agent' => $agent,
            'kinds' => array_map(fn (Kind $one): array => ['value' => $one->value, 'label' => $one->label()], Kind::cases()),
            'agents' => User::query()->whereIn('id', Listing::query()->select('agent_id')->whereNotNull('agent_id'))->orderBy('name')->limit(1000)->get(['id', 'name'])->map(fn (User $one): array => ['value' => (string) $one->id, 'label' => $one->name]),
            'statuses' => array_map(fn (Status $one): array => ['key' => $one->value, 'label' => $one->label(), 'value' => (int) ($counts[$one->value] ?? 0)], Status::cases()),
            'reports' => DB::table('listing_reports')->whereNull('decided_at')->distinct()->count('listing_id'), 'heldCount' => Listing::query()->whereNotNull('held_at')->count(),
            'fromCrm' => Listing::query()->whereNotNull('external_id')->count(), 'photosFailed' => Media::query()->where('status', 'failed')->count(), 'photosWaiting' => Media::query()->where('status', 'waiting')->count(),
        ]);
    }
}
