<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Platform\Audit\Audit;
use App\Platform\Settings\Settings;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class AdminHelpController
{
    public function index(Settings $settings): Response
    {
        return Inertia::render('inbox/admin-help', ['articles' => HelpArticle::query()->orderBy('topic')->orderBy('id')->get()->map(fn (HelpArticle $one): array => ['id' => $one->id, 'slug' => $one->slug, 'title' => $one->title, 'topic' => $one->topic, 'body' => $one->body, 'isPublic' => $one->is_public, 'yes' => $one->yes, 'no' => $one->no]), 'topics' => HelpController::topics(), 'inbound' => ['domain' => $settings->get('inbox.reply-domain'), 'address' => url('/hooks/email/'.Inbound::key())]]);
    }

    public function save(#[CurrentUser] User $user, Request $request, Audit $audit, ?int $id = null): RedirectResponse
    {
        $input = $request->validate(['title' => ['required', 'string', 'max:90'], 'topic' => ['required', Rule::in(array_column(Topic::cases(), 'value'))], 'body' => ['required', 'string', 'min:20', 'max:20000'], 'is_public' => ['required', 'boolean']]);
        $one = $id === null ? new HelpArticle : HelpArticle::query()->whereKey($id)->firstOrFail();

        // The address stays when the title changes, so old links go on working.
        if ($id === null) {
            $slug = Str::slug($input['title']) ?: 'help';
            $one->slug = HelpArticle::query()->where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(4)) : $slug;
        }

        $one->fill([...$input, 'user_id' => $user->id])->save();
        $audit->record('help.changed', "help:{$one->slug}");

        return back()->with('message', $one->is_public ? 'Saved. People can read it now.' : 'Saved. Only SRE sees it.');
    }

    public function look(Request $request): JsonResponse
    {
        return response()->json(['html' => HelpArticle::html($request->validate(['body' => ['required', 'string', 'max:20000']])['body'])]);
    }
}
