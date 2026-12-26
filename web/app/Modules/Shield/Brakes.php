<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Platform\Settings\Settings;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/** While an attack goes on, HQ can stop one part for everyone with one press. The rest of the site goes on. */
final readonly class Brakes
{
    /** key => what stops, what people read, and the addresses. Only changes are stopped; everyone can still look. */
    public const ALL = [
        'join' => ['Nobody new can join', 'For many false accounts at once.', 'Joining is closed for a short time. Please try again later today.', '#^(join|sign-in-with)(/|$)#'],
        'write' => ['Nobody can write to others', 'For a wave of spam or payment tricks. Help requests still come in.', 'Messages are closed for a short time. Please try again later today.', '#^(messages|talks?|ask|rooms|network/\d+/message|campaigns/friends)(/|$)(?!.*(report|leave)$)#'],
        'money' => ['No money leaves', 'For a stolen account of someone who handles money.', 'Payments out are closed for a short time. Your money is safe.', '#^(payout|admin/payouts|group/\d+/(bank|pay|asks))(/|$)(?!.*(cancel|stop|refuse|back)$)#'],
        'files' => ['Nobody can send a file', 'For harmful files.', 'Files are closed for a short time. Please try again later today.', null],
        'machines' => ['No CRM or other machine gets in', 'For a stolen CRM login. Homes stay as they are, and files are sent again later.', 'Closed for a short time. Please send it again later.', '#^(feeds|feeds-door|soldly/news)(/|$)#'],
    ];

    public function __construct(private Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $words = $request->isMethodSafe() ? null : $this->stops($request);

        if ($words === null) {
            return $next($request);
        }

        // A machine reads the number, and tries again by itself.
        if ($request->header('X-Inertia') && ! $request->expectsJson()) {
            return back()->with('message', $words);
        }

        return $request->expectsJson() || $request->is('feeds*', 'soldly/*', 'api/*') ? response()->json(['message' => $words, 'errors' => ['form' => [$words]]], $request->is('api/*', 'feeds*', 'soldly/*') ? 503 : 422, ['Retry-After' => '3600'])
            : Inertia::render('error', ['status' => 503])->toResponse($request)->setStatusCode(503);
    }

    private function stops(Request $request): ?string
    {
        // The switches themselves always work.
        if ($request->is('admin/security/*', 'sign-out', 'login*')) {
            return null;
        }

        foreach (self::ALL as $key => [, , $words, $where]) {
            if ($this->settings->get("shield.stop-{$key}") === true && ($where === null ? count($request->allFiles()) > 0 : preg_match($where, (string) preg_replace('#^api/v\d+/#', '', $request->path())) === 1)) {
                return $words;
            }
        }

        return null;
    }
}
