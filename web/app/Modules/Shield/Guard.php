<?php

declare(strict_types=1);

namespace App\Modules\Shield;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Shield\Contracts\Sign;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\Settings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/** Looks at the security log each minute, and tells the team when it looks like an attack. */
final class Guard
{
    /** Minutes that one look covers. */
    private const WINDOW = 10;

    public function __construct(private readonly Settings $settings, private readonly Log $log, private readonly Notifier $notifier) {}

    /** @return int new alerts */
    public function look(): int
    {
        return $this->accounts() + $this->addresses() + $this->everything() + $this->single();
    }

    /** One account, tried from many places. */
    private function accounts(): int
    {
        $most = (int) $this->settings->get('shield.account-tries');
        $found = $this->tries()->where('who', '!=', '')->groupBy('who', 'is_drill')->havingRaw('sum(times) >= ? and count(distinct address) >= 3', [$most])
            ->selectRaw('who, is_drill, max(user_id) as user_id, sum(times) as times, count(distinct address) as places')->get();

        return $found->sum(fn (stdClass $one): int => $this->raise("account.{$one->who}", 'high', 'Someone tries to get into one account', "{$one->times} wrong tries for one account from {$one->places} addresses in ".self::WINDOW.' minutes. The account has its own limit, so they are stopped.', $one->user_id === null ? 'No account has this email. There is nothing to do.' : 'Call the person if this goes on. Ask them to add a face, fingerprint or authenticator app.', (bool) $one->is_drill, userId: $one->user_id));
    }

    /** One address that tries many accounts, as with a stolen list. */
    private function addresses(): int
    {
        $most = (int) $this->settings->get('shield.address-accounts');
        $close = (int) $this->settings->get('shield.close-minutes');
        $found = $this->tries()->where('address', '!=', '')->groupBy('address', 'is_drill')->havingRaw('count(distinct who) >= ?', [$most])->selectRaw('address, is_drill, sum(times) as times, count(distinct who) as people')->get();

        return $found->sum(function (stdClass $one) use ($close): int {
            if ($close > 0 && ! $one->is_drill && ! $this->log->isClosed($one->address)) {
                $this->log->close($one->address, $close, "Tried {$one->people} accounts", null);
            }

            return $this->raise("address.{$one->address}", 'high', 'One address tries many accounts', "{$one->address} tried {$one->people} accounts, {$one->times} times, in ".self::WINDOW.' minutes. '.($close > 0 && ! $one->is_drill ? "Sign-in is closed for it for {$close} minutes." : 'Sign-in is still open for it.'), 'This is how thieves try a stolen list. Known devices at the same address can still sign in. If it is an office you know, open it again.', (bool) $one->is_drill, address: $one->address);
        });
    }

    /** Many wrong tries over the whole site, far more than usual. */
    private function everything(): int
    {
        $now = (int) $this->tries()->where('is_drill', false)->sum('times');
        $usual = (int) DB::table('security_signs')->whereIn('what', ['wrong', 'blocked'])->where('is_drill', false)->whereBetween('minute', [now()->subDays(7), now()->subHour()])->sum('times') / (7 * 24 * 60 / self::WINDOW);

        return $now >= (int) $this->settings->get('shield.all-tries') && $now >= $usual * 5
            ? $this->raise('everything', 'high', 'Far more wrong tries than usual', "{$now} wrong tries on the whole site in ".self::WINDOW.' minutes. Usual is about '.max(1, (int) round($usual)).'.', 'Look at the addresses below. If it slows the site, switch on "Under attack" at Cloudflare.', false)
            : 0;
    }

    /** Things that matter also when they happen once. */
    private function single(): int
    {
        $found = DB::table('security_signs')->whereIn('what', [Sign::NotMe->value, Sign::BadFile->value, Sign::NoCheck->value])->where('minute', '>=', now()->subMinutes(self::WINDOW))->orderBy('id')->get();

        return $found->sum(function (stdClass $one): int {
            $detail = (array) json_decode((string) $one->detail, true);

            return match ($one->what) {
                Sign::NotMe->value => $this->raise("not-me.{$one->id}", 'high', 'A member says: this was not me', 'Someone signed in to their account with '.($detail['device'] ?? 'a new device').'. Every device is signed out, and the account is locked until they sign in with a code by email.', 'Look at what was changed in the last day, above all bank details. Then call the person.', (bool) $one->is_drill, userId: $one->user_id),
                Sign::BadFile->value => $this->raise('file.'.$one->who, 'medium', 'A file with a virus was stopped', 'It was not saved. Found: '.($detail['virus'] ?? 'not named').'.', 'Often the sender does not know. Tell them that their computer needs a check.', (bool) $one->is_drill, userId: $one->user_id),
                default => $this->raise('no-check', 'high', 'The virus check does not answer', 'People cannot send files until it works again.', 'Start the virus service again on the server, or switch the check off for now.', (bool) $one->is_drill),
            };
        });
    }

    private function tries(): Builder
    {
        return DB::table('security_signs')->whereIn('what', ['wrong', 'blocked'])->where('minute', '>=', now()->subMinutes(self::WINDOW));
    }

    /** The same thing is one alert, for as long as it goes on. */
    /** An alarm that another part of the watch found. */
    public function tell(string $key, string $level, string $title, string $words, string $advice): void
    {
        $this->raise($key, $level, $title, $words, $advice, false);
    }

    private function raise(string $key, string $level, string $title, string $words, string $advice, bool $isDrill, ?string $address = null, ?int $userId = null): int
    {
        $key .= $isDrill ? '.practice' : '';
        // One that a person closed comes back only when it happens again an hour later.
        $old = Alarm::query()->where('key', $key)->where(fn ($query) => $query->where('state', '!=', 'closed')->orWhere('closed_at', '>', now()->subHour()))->latest('id')->first();

        if ($old !== null) {
            $old->state === 'closed' || $old->update(['last_at' => now(), 'words' => $words]);

            return 0;
        }

        $alarm = Alarm::query()->create(['key' => $key, 'level' => $level, 'title' => $title, 'words' => $words, 'advice' => $advice, 'address' => $address, 'user_id' => $userId, 'is_drill' => $isDrill, 'first_at' => now(), 'last_at' => now()]);
        $this->team()->each(fn (User $user) => $this->notifier->tell($user, new Alert(AlertKind::Work, "security.{$alarm->id}", ($isDrill ? 'Practice: ' : '').$title, $words, '/admin/security', isEmailed: $level === 'high')));

        return 1;
    }

    /** @return Collection<int, User> who looks after security */
    public function team(): Collection
    {
        return User::query()->where('is_staff', true)->whereNull('suspended_at')->get()->filter(fn (User $user): bool => $user->staff_areas === null || in_array(StaffArea::Security->value, $user->staff_areas, true))->values();
    }
}
