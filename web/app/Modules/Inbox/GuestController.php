<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The private page of someone without an account. The link in their email is the key. */
final class GuestController
{
    public function __construct(private readonly Bubbles $bubbles) {}

    public function show(Request $request, int $id, string $key): Response|RedirectResponse
    {
        $thread = Thread::query()->whereKey($id)->firstOrFail();

        // They have an account now, so it is in their own inbox.
        if ($thread->guest_email === null) {
            return redirect()->to("/messages/{$thread->id}");
        }

        $thread = $this->find($id, $key);
        $agent = $thread->isSupport() ? 'SRE Support' : (User::query()->whereKey(array_key_first($thread->people()))->value('name') ?? 'the agent');

        return Inertia::render('inbox/guest', ['thread' => ['id' => $thread->id, 'key' => $key, 'name' => $agent, 'about' => $thread->about, 'isSupport' => $thread->isSupport(), 'email' => $thread->guest_email, 'isBlocked' => $thread->is_blocked, 'home' => $thread->topic === 'home' && $thread->subject_id !== null ? "/property/{$thread->subject_id}" : null, ...$this->bubbles->of($thread, null, Side::Asker, fn (int $file): string => "/talk/{$id}/{$key}/files/{$file}")]]);
    }

    public function news(Request $request, int $id, string $key): JsonResponse
    {
        $thread = $this->find($id, $key);

        return response()->json([...$this->bubbles->of($thread, null, Side::Asker, fn (int $file): string => "/talk/{$id}/{$key}/files/{$file}", $request->integer('after'), $request->has('before') ? $request->integer('before') : null), 'seenTo' => 0, 'isClosed' => false, 'isBlocked' => $thread->is_blocked]);
    }

    public function send(Request $request, Post $post, PrivateFiles $files, int $id, string $key): JsonResponse
    {
        $thread = $this->find($id, $key);
        $input = InboxController::check($request);
        abort_if($thread->is_blocked, 422, 'This conversation is closed.');
        $message = $post->write($thread, Side::Asker, null, $input['words'] ?? null, $input['key'], $files->read($input['files'] ?? []));

        return response()->json($this->bubbles->of($thread, null, Side::Asker, fn (int $file): string => "/talk/{$id}/{$key}/files/{$file}", $message->id - 1));
    }

    public function download(PrivateFiles $files, int $id, string $key, int $file): HttpResponse
    {
        $thread = $this->find($id, $key);

        return $files->open(MessageFile::query()->whereKey($file)->whereHas('message', fn ($query) => $query->where('thread_id', $thread->id)->whereNull('removed_at')->where('side', '!=', Side::Note->value))->firstOrFail());
    }

    private function find(int $id, string $key): Thread
    {
        $thread = Thread::query()->whereKey($id)->whereNotNull('guest_email')->firstOrFail();
        abort_unless(hash_equals($thread->guestKey(), $key), 404);

        return $thread;
    }
}
