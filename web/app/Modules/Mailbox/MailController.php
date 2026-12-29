<?php

declare(strict_types=1);

namespace App\Modules\Mailbox;

use App\Models\User;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\People\Contracts\Faces;
use App\Platform\Roles\Role;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

final readonly class MailController
{
    private const PAGE = 25;

    public function __construct(private Letters $letters, private Faces $faces, private AgencyDirectory $directory) {}

    public function index(#[CurrentUser] User $user, Request $request): Response
    {
        return Inertia::render('mailbox/index', [...$this->list($user, $request), 'mail' => null]);
    }

    public function show(#[CurrentUser] User $user, Request $request, int $id): Response
    {
        $line = $this->letters->line($user, $id)->first() ?? abort(404);
        $mail = Mail::query()->findOrFail($id);
        $this->letters->line($user, $id)->whereNull('read_at')->update(['read_at' => now()]);
        // Everything in this conversation that this person has.
        $all = Mail::query()->with(['files', 'from:id,name'])->where(fn ($any) => $any->whereKey($mail->root())->orWhere('thread_id', $mail->root()))->whereNotNull('sent_at')
            ->whereIn('id', DB::table('mail_boxes')->where('user_id', $user->id)->when($line->box !== 'trash', fn ($query) => $query->where('box', '<>', 'trash'))->select('mail_id'))->orderBy('id')->get();
        $lines = DB::table('mail_boxes')->whereIn('mail_id', $all->modelKeys())->get()->groupBy('mail_id');
        $faces = $this->faces->of(array_values(array_unique(array_map(intval(...), $lines->flatten()->pluck('user_id')->all()))));
        $name = fn (int $one): string => $one === $user->id ? 'Me' : ($faces[$one]['name'] ?? 'Member');

        return Inertia::render('mailbox/index', [...$this->list($user, $request, (string) $line->box), 'mail' => $mail->sent_at === null ? null : [
            'id' => $mail->id, 'subject' => $mail->subject, 'box' => $line->box, 'isStar' => (bool) $line->is_star,
            'letters' => $all->map(function (Mail $one) use ($lines, $user, $name, $faces): array {
                $mine = $lines[$one->id]->firstWhere('user_id', $user->id);
                $part = fn (string $which): array => array_values($lines[$one->id]->where('part', $which)->map(fn (stdClass $row): array => ['id' => (int) $row->user_id, 'name' => $name((int) $row->user_id)])->all());

                return [
                    'id' => $one->id, 'from' => $one->from_id === null ? null : ['id' => $one->from_id, 'name' => $name($one->from_id), 'label' => $faces[$one->from_id]['label'] ?? 'Member', 'photo' => $faces[$one->from_id]['photo'] ?? null], 'isMine' => $one->from_id === $user->id,
                    // Only the sender, and the person themself, know about a blind copy.
                    'to' => $part('to'), 'cc' => $part('cc'), 'bcc' => $one->from_id === $user->id ? $part('bcc') : ($mine?->part === 'bcc' ? [['id' => $user->id, 'name' => 'Me']] : []),
                    'subject' => $one->subject, 'body' => $one->body, 'at' => $one->sent_at?->toIso8601String(), 'files' => $one->files->map(fn (MailFile $file): array => $this->file($file)),
                ];
            }),
        ], 'draft' => $mail->sent_at === null ? $this->draft($mail) : null]);
    }

    /** Names, roles and agencies. Never an email address. */
    public function people(#[CurrentUser] User $user, Request $request): JsonResponse
    {
        $words = trim((string) $request->string('q')->limit(40, ''));
        $not = [$user->id];
        // The code of a member is one person, whatever their name.
        $code = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $words));
        $ids = strlen($code) === 8 ? User::query()->where('share_code', $code)->whereKeyNot($user->id)->where('is_staff', false)->whereNull('closes_at')->whereNull('suspended_at')->pluck('id')->map(fn (mixed $id): int => (int) $id)->all() : [];

        foreach (mb_strlen($words) < 2 ? [] : [Role::Agent, Role::Agency, Role::BuyersAgent, Role::PropertyManager, Role::Staff, Role::Seller, Role::Socialiser, Role::Community, Role::Advertiser, Role::Buyer] as $role) {
            $ids = [...$ids, ...array_diff($this->faces->find($role, $words, $not, 6), $ids)];

            if (count($ids) >= 12) {
                break;
            }
        }

        return response()->json($this->names(array_slice(array_values($ids), 0, 12)));
    }

    /** One person, for the Email button on another page. */
    public function person(int $id): JsonResponse
    {
        return response()->json($this->names([$id])[0] ?? abort(404));
    }

    public function store(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $people = fn (string $part): array => [$part => ['array', 'max:'.Letters::MOST_PEOPLE], "{$part}.*" => ['integer']];
        $input = $request->validate([
            'id' => ['nullable', 'integer'], 'answers' => ['nullable', 'integer'], 'send' => ['required', 'boolean'], ...$people('to'), ...$people('cc'), ...$people('bcc'),
            'subject' => [Rule::requiredIf($request->boolean('send')), 'nullable', 'string', 'max:150'], 'body' => [Rule::requiredIf($request->boolean('send')), 'nullable', 'string', 'max:20000'],
            'files' => ['array', 'max:'.MailFiles::MOST], 'files.*' => MailFiles::RULES, 'keep' => ['array'], 'keep.*' => ['integer'],
        ], ['subject.required' => 'Write a subject.', 'body.required' => 'Write something first.', 'files.max' => 'At most '.MailFiles::MOST.' files in one mail.', 'files.*.mimes' => 'Use a PDF or a photo.', 'files.*.max' => 'Each file can be up to 10 MB.']);
        $mail = isset($input['id']) ? Mail::query()->where('from_id', $user->id)->whereNull('sent_at')->findOrFail((int) $input['id']) : null;
        $answers = isset($input['answers']) && $this->letters->line($user, (int) $input['answers'])->exists() ? Mail::query()->whereNotNull('sent_at')->find((int) $input['answers']) : null;
        $ids = fn (string $part): array => array_values(array_unique(array_map(intval(...), $input[$part] ?? [])));

        // Sent whole or not at all: a mail that is refused does not leave a second draft behind.
        DB::transaction(function () use ($user, $request, $mail, $answers, $ids, $input): void {
            $made = $this->letters->draft($user, $mail, $answers, ['to' => $ids('to'), 'cc' => $ids('cc'), 'bcc' => $ids('bcc')], trim($input['subject'] ?? ''), trim($input['body'] ?? ''), array_values($request->file('files', [])), $ids('keep'));
            (bool) $input['send'] && $this->letters->send($user, $made);
        });

        return redirect('/mail'.((bool) $input['send'] ? ($answers === null ? '?box=sent' : "/{$answers->id}") : '?box=drafts'))->with('message', (bool) $input['send'] ? 'Sent.' : 'Kept in Drafts.');
    }

    public function change(#[CurrentUser] User $user, Request $request): RedirectResponse
    {
        $input = $request->validate(['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer'], 'do' => ['required', Rule::in(['inbox', 'spam', 'trash', 'back', 'gone', 'read', 'unread', 'star', 'plain'])]]);
        $ids = array_values(array_map(intval(...), $input['ids']));
        $lines = DB::table('mail_boxes')->where('user_id', $user->id)->whereIn('mail_id', $ids);
        $words = ['inbox' => 'Moved to Inbox. New mails of this sender come here again.', 'spam' => 'Moved to Spam. New mails of this sender go there too.', 'trash' => 'Moved to Trash. It stays there for 30 days.', 'back' => 'Put back.', 'gone' => 'Gone for good.'][$input['do']] ?? null;

        match ($input['do']) {
            'read' => $lines->whereNull('read_at')->update(['read_at' => now()]), 'unread' => $lines->update(['read_at' => null]),
            'star' => $lines->update(['is_star' => true]), 'plain' => $lines->update(['is_star' => false]),
            default => $this->letters->move($user, $ids, $input['do']),
        };

        return ($request->boolean('leave') ? redirect('/mail') : back())->with('message', $words);
    }

    public function report(#[CurrentUser] User $user, Request $request, int $id): RedirectResponse
    {
        $this->letters->line($user, $id)->where('part', '<>', 'from')->exists() || abort(404);
        $why = $request->validate(['why' => ['required', Rule::in(array_keys(ReportsController::WHY))]], ['why.required' => 'Choose a reason.'])['why'];
        DB::table('mail_reports')->insertOrIgnore(['mail_id' => $id, 'user_id' => $user->id, 'why' => $why, 'created_at' => now()]);
        $this->letters->move($user, [$id], 'spam');

        return redirect('/mail')->with('message', 'Thank you. SRE looks at it, and it is in your Spam.');
    }

    public function download(#[CurrentUser] User $user, MailFiles $files, int $id): HttpResponse
    {
        $file = MailFile::query()->findOrFail($id);
        $this->letters->line($user, $file->mail_id)->exists() || abort(404);

        return $files->open($file);
    }

    /** @return array<string, mixed> */
    private function list(User $user, Request $request, ?string $open = null): array
    {
        $box = in_array($request->query('box'), [...Letters::BOXES, 'star'], true) ? (string) $request->query('box') : ($open ?? 'inbox');
        $find = trim((string) $request->string('find')->limit(60, ''));
        $like = '%'.addcslashes($find, '%_\\').'%';
        $page = DB::table('mail_boxes as line')->join('mails', 'mails.id', '=', 'line.mail_id')->leftJoin('users as writer', 'writer.id', '=', 'mails.from_id')->where('line.user_id', $user->id)
            ->when($box === 'star', fn ($query) => $query->where('line.is_star', true)->where('line.box', '<>', 'trash'), fn ($query) => $query->where('line.box', $box))
            ->when($find !== '', fn ($query) => $query->where(fn ($any) => $any->whereLike('mails.subject', $like)->orWhereLike('mails.body', $like)->orWhereLike('writer.name', $like)))
            ->orderByRaw('coalesce(mails.sent_at, mails.updated_at) desc')->orderByDesc('mails.id')->paginate(self::PAGE, ['mails.id', 'subject', 'from_id', 'drafted', 'sent_at', 'mails.updated_at', 'line.part', 'read_at', 'is_star', DB::raw('left(body, 140) as start'), DB::raw('exists(select 1 from mail_files where mail_files.mail_id = mails.id) as has_file')])->withQueryString();
        $rows = collect($page->items());
        $others = DB::table('mail_boxes')->whereIn('mail_id', $rows->where('from_id', $user->id)->pluck('id'))->whereIn('part', ['to', 'cc', 'bcc'])->orderBy('id')->get(['mail_id', 'user_id'])->groupBy('mail_id');
        $drafted = fn (stdClass $one): array => $one->drafted === null ? [] : (json_decode((string) $one->drafted, true)['to'] ?? []);
        $faces = $this->faces->of(array_values(array_unique(array_map(intval(...), array_filter([...$rows->pluck('from_id')->all(), ...$others->flatten()->pluck('user_id')->all(), ...$rows->flatMap($drafted)->all()])))));
        $counts = DB::table('mail_boxes')->where('user_id', $user->id)->selectRaw("count(*) filter (where box = 'inbox' and read_at is null) as inbox, count(*) filter (where box = 'drafts') as drafts, count(*) filter (where box = 'spam' and read_at is null) as spam")->first();

        return [
            'box' => $box, 'find' => $find, 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'found' => $page->total(), 'counts' => ['inbox' => (int) ($counts->inbox ?? 0), 'drafts' => (int) ($counts->drafts ?? 0), 'spam' => (int) ($counts->spam ?? 0)],
            'draft' => null, 'to' => $request->integer('to') ?: null, 'about' => trim((string) $request->string('about')->limit(120, '')),
            'mails' => $rows->map(function (stdClass $one) use ($user, $others, $faces, $drafted): array {
                $people = $one->sent_at === null ? $drafted($one) : ($others->get($one->id)?->pluck('user_id')->all() ?? []);
                $names = array_map(fn (mixed $id): string => $faces[(int) $id]['name'] ?? 'Member', $people);
                $isMine = $one->from_id === $user->id;

                return ['id' => (int) $one->id, 'name' => $isMine ? ($names === [] ? 'Nobody yet' : 'To '.implode(', ', array_slice($names, 0, 2)).(count($names) > 2 ? ' and '.(count($names) - 2).' more' : '')) : ($faces[(int) $one->from_id]['name'] ?? 'Member'), 'subject' => $one->subject, 'start' => $one->start, 'at' => CarbonImmutable::parse($one->sent_at ?? $one->updated_at)->toIso8601String(), 'isNew' => $one->read_at === null, 'isStar' => (bool) $one->is_star, 'hasFile' => (bool) $one->has_file, 'isMine' => $isMine];
            }),
        ];
    }

    /** Easier to read and to say in two halves. */
    public static function code(string $code): string
    {
        return trim(chunk_split($code, 4, ' '));
    }

    /** @return array<string, mixed> */
    private function draft(Mail $mail): array
    {
        $people = $mail->drafted ?? ['to' => [], 'cc' => [], 'bcc' => []];

        return ['id' => $mail->id, 'answers' => $mail->thread_id, 'to' => $this->names($people['to']), 'cc' => $this->names($people['cc']), 'bcc' => $this->names($people['bcc']), 'subject' => $mail->subject === 'No subject' ? '' : $mail->subject, 'body' => $mail->body, 'files' => $mail->files()->get()->map(fn (MailFile $file): array => $this->file($file))];
    }

    /** @return array{id: int, name: string, size: int, isPicture: bool, link: string} */
    private function file(MailFile $file): array
    {
        return ['id' => $file->id, 'name' => $file->name, 'size' => $file->size, 'isPicture' => $file->mime === 'image/webp', 'link' => "/mail/files/{$file->id}"];
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id: int, name: string, label: string, photo: string|null, more: string}>
     */
    private function names(array $ids): array
    {
        $faces = $this->faces->of($ids);
        // Two people can have one name. The agency, the month they joined and the member code tell them apart. A person finds their code in My profile.
        $known = User::query()->whereKey($ids)->get(['id', 'created_at', 'share_code'])->keyBy('id');
        $works = array_filter(array_map(fn (int $id): ?string => $this->directory->names(array_slice($this->directory->of($id), 0, 1))[$this->directory->of($id)[0] ?? 0] ?? null, array_combine($ids, $ids)));

        return array_map(fn (int $id): array => ['id' => $id, 'name' => $faces[$id]['name'], 'label' => $faces[$id]['label'], 'photo' => $faces[$id]['photo'], 'more' => implode(', ', array_filter([$works[$id] ?? null, 'since '.$known[$id]->created_at->format('F Y'), 'code '.self::code((string) $known[$id]->share_code)]))], array_values(array_filter($ids, fn (int $id): bool => isset($faces[$id]))));
    }
}
