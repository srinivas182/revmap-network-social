<?php

declare(strict_types=1);

namespace App\Modules\Inbox;

use App\Models\User;
use App\Platform\Audit\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** Messages that people reported. SRE reads the message and a few around it, and every look is written down. */
final class ReportsController
{
    public const WHY = ['scam' => 'A payment trick or a scam', 'rude' => 'Rude or threatening', 'spam' => 'Spam', 'unfair' => 'Treats people unfairly', 'other' => 'Something else'];

    public function index(Audit $audit): Response
    {
        $rows = DB::table('thread_reports')->join('thread_messages as m', 'm.id', '=', 'message_id')->join('threads', 'threads.id', '=', 'm.thread_id')->leftJoin('users as writer', 'writer.id', '=', 'm.user_id')->leftJoin('users as teller', 'teller.id', '=', 'thread_reports.user_id')->whereNull('decided_at')->orderBy('thread_reports.id')->limit(20)
            ->get(['thread_reports.*', 'm.thread_id', 'threads.about', 'threads.name', 'writer.name as writer', 'writer.id as writer_id', 'teller.name as teller']);
        $rows->isEmpty() || $audit->record('messages.reports-read', 'reports', after: ['reports' => $rows->pluck('id')->all()]);

        return Inertia::render('inbox/reports', ['reports' => $rows->map(function (stdClass $one): array {
            $around = Message::query()->where('thread_id', $one->thread_id)->whereBetween('id', [(int) Message::query()->where('thread_id', $one->thread_id)->where('id', '<=', $one->message_id)->orderByDesc('id')->skip(2)->value('id'), $one->message_id])->orderBy('id')->with('user:id,name')->limit(3)->get();

            return ['id' => $one->id, 'why' => self::WHY[$one->why] ?? $one->why, 'words' => $one->words, 'at' => CarbonImmutable::parse($one->created_at)->toIso8601String(), 'about' => $one->about, 'writer' => $one->writer ?? $one->name, 'writerId' => $one->writer_id, 'teller' => $one->teller, 'messages' => $around->map(fn (Message $line): array => ['id' => $line->id, 'who' => $line->user->name ?? $one->name, 'words' => $line->words, 'isIt' => $line->id === (int) $one->message_id])];
        }), 'decided' => DB::table('thread_reports')->whereNotNull('decided_at')->where('decided_at', '>', now()->subDays(30))->selectRaw('decision, count(*) as total')->groupBy('decision')->pluck('total', 'decision')]);
    }

    public function decide(#[CurrentUser] User $user, Request $request, Audit $audit, int $id): RedirectResponse
    {
        $decision = $request->validate(['decision' => ['required', Rule::in(['fine', 'removed', 'stopped'])]])['decision'];
        $report = DB::table('thread_reports')->where('id', $id)->whereNull('decided_at')->first() ?? abort(404);

        DB::transaction(function () use ($report, $decision, $user): void {
            DB::table('thread_reports')->where('message_id', $report->message_id)->whereNull('decided_at')->update(['decision' => $decision, 'decided_by' => $user->id, 'decided_at' => now()]);
            $message = Message::query()->whereKey($report->message_id)->firstOrFail();
            $decision === 'fine' || $message->update(['removed_at' => now()]);

            // The list shows the start of the last message, so that goes as well.
            if ($decision !== 'fine' && $message->thread->last_id === $message->id) {
                $message->thread->update(['last_words' => 'SRE removed this message']);
            }

            if ($decision === 'stopped') {
                $message->thread->update(['is_blocked' => true]);
                $message->user_id === null || DB::table('thread_stops')->insertOrIgnore(['user_id' => $message->user_id, 'created_at' => now()]);
            }
        });

        $audit->record("messages.report-{$decision}", "report:{$id}");

        return back()->with('message', ['fine' => 'Kept as it is.', 'removed' => 'The message is gone.', 'stopped' => 'The message is gone, and this person cannot write to others.'][$decision]);
    }
}
