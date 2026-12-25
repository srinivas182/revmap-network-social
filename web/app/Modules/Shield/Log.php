<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Models\User;
use App\Modules\Shield\Contracts\Sign;
use App\Modules\Shield\Contracts\Watch;
use App\Platform\Settings\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Log implements Watch
{
    public function __construct(private readonly Request $request, private readonly Settings $settings) {}

    public function note(Sign $what, ?string $email = null, ?User $user = null, array $detail = []): void
    {
        $this->keep($what, (string) $this->request->ip(), $email, $user?->id, $detail);
    }

    /** @param array<string, string|null> $detail */
    public function keep(Sign $what, string $address, ?string $email, ?int $userId, array $detail = [], bool $isDrill = false): void
    {
        // A log that is full or slow must never stop someone who signs in.
        rescue(fn () => DB::table('security_signs')->upsert([[
            'minute' => now()->startOfMinute(), 'what' => $what->value, 'address' => $address, 'who' => $email === null ? '' : sha1(Str::lower($email)), 'user_id' => $userId, 'times' => 1,
            'detail' => $detail === [] ? null : json_encode($detail), 'is_drill' => $isDrill,
        ]], ['minute', 'what', 'address', 'who', 'is_drill'], ['times' => DB::raw('security_signs.times + 1')]));
    }

    public function isClosed(string $address): bool
    {
        return in_array($address, Cache::remember('shield.closed', 60, fn (): array => DB::table('closed_addresses')->where('until', '>', now())->pluck('address')->all()), true);
    }

    public function close(string $address, int $minutes, string $reason, ?int $by): void
    {
        DB::table('closed_addresses')->upsert([['address' => $address, 'until' => now()->addMinutes($minutes), 'reason' => $reason, 'by_user_id' => $by, 'created_at' => now()]], ['address'], ['until', 'reason', 'by_user_id', 'created_at']);
        Cache::forget('shield.closed');
    }

    public function open(string $address): void
    {
        DB::table('closed_addresses')->where('address', $address)->delete();
        Cache::forget('shield.closed');
    }

    public function country(Request $request): ?string
    {
        $country = $this->settings->get('shield.cloudflare') === true ? $request->header('CF-IPCountry') : null;

        // XX and T1 mean "not known" and "Tor".
        return is_string($country) && preg_match('/^[A-Z]{2}$/', $country) === 1 && $country !== 'XX' ? $country : null;
    }
}
