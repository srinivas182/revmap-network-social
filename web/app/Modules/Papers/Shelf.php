<?php

declare(strict_types=1);

namespace App\Modules\Papers;

use App\Models\User;
use App\Modules\Files\Contracts\BadPicture;
use App\Modules\Files\Contracts\PictureMaker;
use App\Modules\Leads\Contracts\VisitLeads;
use App\Modules\Listings\Contracts\VisitHome;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Messenger;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Search\Contracts\HomeFolders;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\HeaderUtils;

/** Keeps the documents of homes encrypted, and gives them to people who ask. */
final readonly class Shelf
{
    public const MOST = 20;

    public function __construct(private PictureMaker $pictures, private HomeFolders $folders, private VisitLeads $leads, private Messenger $messenger, private Notifier $notifier) {}

    /** The words beside the button. The person knows who gets their name. */
    public static function agreement(VisitHome $home): string
    {
        return "Send me the documents, and give my name, email and phone to {$home->host}, so they can help me with this home.";
    }

    public function add(int $homeId, User $by, UploadedFile $file, string $kind, bool $isPublic, bool $isSent): Paper
    {
        if (Paper::query()->where('listing_id', $homeId)->count() >= self::MOST) {
            throw ValidationException::withMessages(['file' => 'A home can have '.self::MOST.' documents. Please remove one first.']);
        }

        $isPaper = $file->getMimeType() === 'application/pdf';

        try {
            // A phone writes inside a photo where it was taken. The new picture does not have it.
            $bytes = $isPaper ? (string) $file->get() : $this->pictures->clean((string) $file->get(), 2400);
        } catch (BadPicture $bad) {
            throw ValidationException::withMessages(['file' => $bad->getMessage()]);
        }

        $path = 'papers/'.Str::random(40);
        Storage::disk('local')->put($path, Crypt::encryptString($bytes));
        $clean = trim(Str::limit((string) preg_replace(['/\.(pdf|jpe?g|png|webp)$/i', '/[^\pL\pN._ -]/u'], '', $file->getClientOriginalName()), 120, '')) ?: (Paper::KINDS[$kind] ?? 'Document');

        return Paper::query()->create(['listing_id' => $homeId, 'user_id' => $by->id, 'kind' => $kind, 'name' => $clean.($isPaper ? '.pdf' : '.webp'), 'path' => $path, 'mime' => $isPaper ? 'application/pdf' : 'image/webp', 'size' => strlen($bytes), 'is_public' => $isPublic, 'is_sent' => $isSent]);
    }

    public function open(Paper $paper): Response
    {
        $bytes = Storage::disk('local')->get($paper->path) ?? abort(404);

        return response(Crypt::decryptString($bytes), 200, [
            'Content-Type' => $paper->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex',
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $paper->name, (string) preg_replace('/[^A-Za-z0-9._-]/', '_', $paper->name)),
        ]);
    }

    public function drop(Paper $paper): void
    {
        $paper->delete();
        Storage::disk('local')->delete($paper->path);
    }

    /** @return int the folder with the home and its documents */
    public function give(VisitHome $home, User $user): int
    {
        $papers = Paper::query()->where(['listing_id' => $home->id, 'is_sent' => true])->orderBy('id')->get();
        abort_if($papers->isEmpty(), 404);
        $ask = DB::table('home_paper_asks')->where(['listing_id' => $home->id, 'user_id' => $user->id])->first();
        $isNew = $ask === null || $ask->ended_at !== null;
        $folder = DB::transaction(function () use ($home, $user, $papers, $isNew): int {
            DB::table('home_paper_asks')->upsert([['listing_id' => $home->id, 'user_id' => $user->id, 'asked_at' => now(), 'ended_at' => null]], ['listing_id', 'user_id'], $isNew ? ['asked_at', 'ended_at'] : ['ended_at']);
            $isNew && $this->leads->note($home->id, ['name' => $user->name, 'email' => $user->email, 'phone' => $user->phone], $user->id, 'papers', $papers->map(fn (Paper $one): string => Paper::KINDS[$one->kind] ?? 'Other')->unique()->implode(', '), self::agreement($home), ['contract'], needsAnswer: true);

            return $this->folders->put($user, $home->id, $home->address, array_values($papers->map(fn (Paper $one): array => ['source' => "paper.{$one->id}", 'name' => $one->name, 'mime' => $one->mime, 'size' => $one->size, 'bytes' => (string) Storage::disk('local')->get($one->path), 'tag' => Paper::TAGS[$one->kind] ?? 'general'])->all()));
        });

        if ($isNew) {
            $names = $papers->map(fn (Paper $one): string => (Paper::KINDS[$one->kind] ?? 'Other').": {$one->name}")->all();
            $title = 'The home and its documents are in your Saved section';
            $this->messenger->email($user->email, new Letter("Documents of {$home->address}", $title, $user->firstName(), ["We added {$home->fullAddress} to your Saved section. These documents are there for you to read:", ...array_values($names)], button: 'Open the folder', link: url("/saved/folders/{$folder}?tab=files"), note: 'You get this email because you asked for the documents. When you delete the folder, the agent hears that you are not interested any more.', key: 'papers.sent'));
            $agent = $home->agentId === null ? null : User::query()->find($home->agentId);
            $agent === null || $this->notifier->tell($agent, new Alert(AlertKind::Lead, "papers.{$home->id}.{$user->id}.".now()->timestamp, "{$user->name} asked for the documents", $home->fullAddress, '/enquiries'));
        }

        return $folder;
    }
}
