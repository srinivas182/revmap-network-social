<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Answers first, a person when that is not enough. */
final class HelpController
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->string('q')->limit(120, ''));
        $all = $search === '' ? HelpArticle::query()->where('is_public', true)->orderBy('id')->get() : HelpArticle::matching($search, 12);

        return Inertia::render('inbox/help', ['search' => $search, 'articles' => $all->map(self::line(...)), 'topics' => self::topics()]);
    }

    public function show(string $slug): Response
    {
        $one = HelpArticle::query()->where(['slug' => $slug, 'is_public' => true])->firstOrFail();

        return Inertia::render('inbox/article', ['article' => ['slug' => $one->slug, 'title' => $one->title, 'topic' => Topic::tryFrom($one->topic)?->label(), 'html' => HelpArticle::html($one->body), 'changedAt' => $one->updated_at->toIso8601String()], 'more' => HelpArticle::query()->where(['topic' => $one->topic, 'is_public' => true])->whereKeyNot($one->id)->orderByDesc('yes')->limit(4)->get()->map(self::line(...))]);
    }

    /** While someone types a question, so the answer may come before they send it. */
    public function find(Request $request): JsonResponse
    {
        return response()->json(['articles' => HelpArticle::matching((string) $request->string('q')->limit(300, ''), 3)->map(self::line(...)), 'topics' => self::topics()]);
    }

    public function vote(Request $request, string $slug): JsonResponse
    {
        $good = (bool) $request->validate(['good' => ['required', 'boolean']])['good'];
        // One voice for each visit.
        $key = "help.voted.{$slug}";

        if (! $request->session()->has($key)) {
            HelpArticle::query()->where('slug', $slug)->increment($good ? 'yes' : 'no');
            $request->session()->put($key, true);
        }

        return response()->json(['ok' => true]);
    }

    public function ask(#[CurrentUser] ?User $user, Request $request, Desk $desk, PrivateFiles $files): RedirectResponse
    {
        $input = $request->validate([
            'name' => [Rule::requiredIf($user === null), 'nullable', 'string', 'max:80'], 'email' => [Rule::requiredIf($user === null), 'nullable', 'email:rfc,filter', 'max:190'], 'topic' => ['required', Rule::in(array_column(Topic::cases(), 'value'))],
            'title' => ['required', 'string', 'max:120'], 'words' => ['required', 'string', 'max:4000'], 'files' => ['array', 'max:5'], 'files.*' => PrivateFiles::RULES,
        ], ['topic.required' => 'Choose what it is about.', 'title.required' => 'Give it a short title.', 'words.required' => 'Tell us what happened.', 'email.required' => 'We need your email to answer you.', 'files.*.max' => 'Each file can be up to 10 MB.', 'files.*.mimes' => 'Only photos and PDF files can be sent.']);

        // People never see this box. A program that fills in every box does.
        if (filled($request->input('company_url'))) {
            return back()->with('message', 'Sent.');
        }

        $read = $files->read(array_values($input['files'] ?? []));
        $thread = $desk->start($user, (string) ($input['name'] ?? ''), $input['email'] ?? null, Topic::from($input['topic']), $input['title'], $input['words'], $read);

        return $user === null ? back()->with('message', "Sent. We answer by email at {$input['email']}.") : redirect("/messages/{$thread->id}")->with('message', 'Sent. The answer comes here.');
    }

    /** @return array{slug: string, title: string, topic: string, start: string} */
    private static function line(HelpArticle $one): array
    {
        return ['slug' => $one->slug, 'title' => $one->title, 'topic' => $one->topic, 'start' => Str::limit(HelpArticle::plain($one->body), 110)];
    }

    /** @return list<array{key: string, label: string}> */
    public static function topics(): array
    {
        return array_map(fn (Topic $one): array => ['key' => $one->value, 'label' => $one->label()], Topic::cases());
    }
}
