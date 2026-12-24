<?php

declare(strict_types=1);

namespace App\Modules\Listings;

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
        $page = Listing::query()->with('agent:id,name')->withCount(['media as photos' => fn ($media) => $media->where('status', 'ready')])
            ->when($status !== null, fn ($query) => $query->where('status', $status?->value))
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($inner) => $inner->whereLike('street', $like)->orWhereLike('suburb', $like)->orWhere('postcode', $search)->orWhere('external_id', $search));
            })->latest('id')->cursorPaginate(30)->withQueryString();
        $names = $directory->names(array_values(array_unique(array_filter(array_column($page->items(), 'agency_id')))));
        $counts = Listing::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return Inertia::render('listings/admin', [
            'search' => $search, 'show' => $status?->value,
            'listings' => array_map(fn (Listing $one): array => [
                'id' => $one->id, 'address' => $one->address(), 'agency' => $names[$one->agency_id] ?? null, 'agent' => $one->agent->name ?? $one->crm_agent['name'] ?? null, 'status' => $one->status->value, 'statusLabel' => $one->status->label(),
                'price' => $one->priceLabel(), 'photos' => (int) $one->getAttribute('photos'), 'fromCrm' => $one->fromCrm(), 'held' => $one->held_why, 'changedAt' => $one->updated_at->toIso8601String(),
            ], $page->items()),
            'older' => $page->nextPageUrl(), 'newer' => $page->previousPageUrl(),
            'statuses' => array_map(fn (Status $one): array => ['key' => $one->value, 'label' => $one->label(), 'value' => (int) ($counts[$one->value] ?? 0)], Status::cases()),
            'reports' => DB::table('listing_reports')->whereNull('decided_at')->distinct()->count('listing_id'), 'heldCount' => Listing::query()->whereNotNull('held_at')->count(),
            'fromCrm' => Listing::query()->whereNotNull('external_id')->count(), 'photosFailed' => Media::query()->where('status', 'failed')->count(), 'photosWaiting' => Media::query()->where('status', 'waiting')->count(),
        ]);
    }
}
