<?php

declare(strict_types=1);

namespace App\Modules\Mailbox;

use App\Models\User;
use App\Modules\Inbox\Contracts\Conversations;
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

/** SRE reads only the mails that somebody reported. Every look is written down. */
final readonly class ReportsController
{
    public const WHY = ['scam' => 'A payment trick or a scam', 'rude' => 'Rude or threatening', 'spam' => 'Spam', 'other' => 'Something else'];

    public function __construct(private Audit $audit) {}

    public function index(): Response
    {
        $rows = DB::table('mail_reports')->join('mails', 'mails.id', '=', 'mail_id')->leftJoin('users as writer', 'writer.id', '=', 'from_id')->join('users as teller', 'teller.id', '=', 'mail_reports.user_id')->whereNull('decided_at')->orderBy('mail_reports.id')->limit(50)
            ->get(['mail_reports.id', 'why', 'mail_reports.created_at', 'subject', 'body', 'writer.name as writer', 'writer.id as writer_id', 'teller.name as teller']);
        $rows->isEmpty() || $this->audit->record('mail.reports-read', 'mail', after: ['reports' => $rows->pluck('id')->all()]);

        return Inertia::render('mailbox/reports', ['reports' => $rows->map(fn (stdClass $one): array => ['id' => (int) $one->id, 'why' => self::WHY[$one->why] ?? $one->why, 'at' => CarbonImmutable::parse($one->created_at)->toIso8601String(), 'subject' => $one->subject, 'body' => $one->body, 'writer' => $one->writer ?? 'Member', 'writerId' => $one->writer_id, 'teller' => $one->teller]), 'sent' => Mail::query()->where('sent_at', '>', now()->subDays(30))->count()]);
    }

    public function decide(#[CurrentUser] User $user, Request $request, Conversations $talks, int $id): RedirectResponse
    {
        $decision = $request->validate(['decision' => ['required', Rule::in(['fine', 'removed', 'stopped'])]])['decision'];
        $report = DB::table('mail_reports')->where('id', $id)->whereNull('decided_at')->first() ?? abort(404);

        DB::transaction(function () use ($report, $decision, $user, $talks): void {
            DB::table('mail_reports')->where('mail_id', $report->mail_id)->whereNull('decided_at')->update(['decision' => $decision, 'decided_by' => $user->id, 'decided_at' => now()]);
            $mail = Mail::query()->whereKey((int) $report->mail_id)->firstOrFail();

            if ($decision !== 'fine') {
                DB::table('mail_boxes')->where('mail_id', $mail->id)->where('part', '<>', 'from')->delete();
            }

            $decision === 'stopped' && $mail->from_id !== null && $talks->stop($mail->from_id);
        });
        $this->audit->record("mail.report-{$decision}", "mail-report:{$id}");

        return back()->with('message', ['fine' => 'Kept as it is.', 'removed' => 'The mail is gone for everyone who got it.', 'stopped' => 'The mail is gone, and this person cannot write to others.'][$decision]);
    }
}
