<?php

declare(strict_types=1);

namespace App\Modules\Campaigns;

use App\Platform\Moments\Owner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as Plain;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;

/** For the person who got the email. No account is needed. */
final readonly class PublicController
{
    /** A program that checks emails for viruses opens every link. So this page asks once, and the mailbox has its own button. */
    public function ask(string $token): Response
    {
        $send = $this->find($token);

        return Inertia::render('campaigns/stop', ['token' => $token, 'company' => $this->company($send), 'isDone' => DB::table('campaign_stops')->where(['scope' => $send->scope, 'person' => $send->person])->exists()]);
    }

    /** From the page, and from the button of the mailbox itself. */
    public function stop(Request $request, Sender $sender, string $token): RedirectResponse|Plain
    {
        $send = $this->find($token);
        DB::table('campaign_stops')->insertOrIgnore(['scope' => $send->scope, 'person' => $send->person, 'created_at' => now()]);
        $sender->stopped(self::owner($send), (string) $send->person);

        return $request->has('List-Unsubscribe') ? response('', 200) : redirect("/campaigns/stop/{$token}");
    }

    public function go(string $token): RedirectResponse
    {
        $send = $this->find($token);
        DB::table('campaign_sends')->where('id', $send->id)->update(['clicked_at' => $send->clicked_at ?? now(), 'opened_at' => $send->opened_at ?? now()]);

        // Only a link that we wrote ourselves, never one from the address.
        return redirect()->away($send->link !== null && Str::startsWith($send->link, url('/')) ? $send->link : url('/'));
    }

    public function seen(string $token): Plain
    {
        DB::table('campaign_sends')->where('token', $token)->whereNull('opened_at')->update(['opened_at' => now()]);

        return response((string) base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), 200, ['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store, private']);
    }

    private function find(string $token): stdClass
    {
        return DB::table('campaign_sends')->where('token', $token)->first() ?? abort(404);
    }

    private function company(stdClass $send): string
    {
        $owner = self::owner($send);

        return app(Sender::class)->names($owner, $owner->userId)['company'];
    }

    private static function owner(stdClass $send): Owner
    {
        [$kind, $id] = [...explode(':', (string) $send->scope), null];

        return new Owner($kind === 'a' ? (int) $id : null, $kind === 'u' ? (int) $id : null);
    }
}
