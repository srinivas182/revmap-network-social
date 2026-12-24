<?php

declare(strict_types=1);

namespace App\Modules\Site;

use App\Models\User;
use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final class AdminPagesController
{
    public function index(Pages $pages): Response
    {
        return Inertia::render('site/admin-pages', ['pages' => array_map(fn (SitePage $one): array => ['slug' => $one->value, 'legal' => $one->isLegal(), 'versions' => DB::table('site_pages')->where('slug', $one->value)->count(), ...collect($pages->get($one))->only(['title', 'changedAt'])->all()], SitePage::cases())]);
    }

    public function edit(Pages $pages, string $page): Response
    {
        $which = SitePage::from($page);
        $words = $pages->get($which);

        return Inertia::render('site/admin-page', [
            'slug' => $page, 'legal' => $which->isLegal(), ...$words, 'original' => $pages->original($which),
            'versions' => DB::table('site_pages')->leftJoin('users', 'users.id', '=', 'user_id')->where('slug', $page)->orderByDesc('site_pages.id')->limit(20)->get(['site_pages.id', 'site_pages.created_at', 'users.name'])->map(fn (stdClass $one): array => ['id' => $one->id, 'at' => CarbonImmutable::parse($one->created_at)->toIso8601String(), 'by' => $one->name]),
        ]);
    }

    public function look(Request $request, Pages $pages): JsonResponse
    {
        return response()->json(['html' => $pages->html($request->validate(['body' => ['required', 'string', 'max:100000']])['body'])]);
    }

    public function update(#[CurrentUser] User $user, Request $request, Audit $audit, string $page): RedirectResponse
    {
        $input = $request->validate(['title' => ['required', 'string', 'max:100'], 'body' => ['required', 'string', 'min:40', 'max:100000']]);
        DB::table('site_pages')->insert([...$input, 'slug' => SitePage::from($page)->value, 'user_id' => $user->id, 'created_at' => now()]);
        $audit->record('page.changed', "page:{$page}", after: ['title' => $input['title']]);

        return back()->with('message', 'Saved. Visitors see it now.');
    }
}
