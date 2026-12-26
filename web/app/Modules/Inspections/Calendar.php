<?php

declare(strict_types=1);

namespace App\Modules\Inspections;

use App\Models\User;
use App\Modules\Inspections\Contracts\Calendars;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Platform\Features\Features;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\RoleSource;
use App\Platform\Support\CalendarFile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A private address that a calendar reads by itself, so visits appear there without copying. */
final class Calendar implements Calendars
{
    public function __construct(private readonly OpenTimes $times, private readonly RoleSource $roles, private readonly Features $features) {}

    public function of(User $user): ?array
    {
        return $this->features->enabled('inspections.on', $user) ? $this->link($user) : null;
    }

    /** @return array{link: string, google: string, app: string} */
    public function link(User $user): array
    {
        DB::table('calendar_links')->insertOrIgnore(['user_id' => $user->id, 'token' => Str::random(40), 'created_at' => now()]);
        $link = url('/calendar/'.DB::table('calendar_links')->where('user_id', $user->id)->value('token').'.ics');
        $app = (string) preg_replace('/^https?:/', 'webcal:', $link);

        return ['link' => $link, 'app' => $app, 'google' => 'https://calendar.google.com/calendar/r?cid='.rawurlencode($app)];
    }

    /** The old address stops at once. */
    public function renew(User $user): void
    {
        DB::table('calendar_links')->where('user_id', $user->id)->update(['token' => Str::random(40), 'created_at' => now()]);
    }

    public function file(string $token): ?string
    {
        $user = User::query()->whereKey(DB::table('calendar_links')->where('token', $token)->value('user_id') ?? 0)->first();

        if ($user === null) {
            return null;
        }

        [$from, $to] = [CarbonImmutable::now()->subDays(30), CarbonImmutable::now()->addDays(120)];
        $events = [];

        foreach (Booking::query()->where('person_id', $user->id)->whereIn('status', ['asked', 'booked'])->whereBetween('starts_at', [$from, $to])->get() as $one) {
            $home = $this->times->home($one->listing_id);
            $home === null || $events["visit-{$one->id}"] = CalendarFile::event("visit-{$one->id}", $one->starts_at, $one->ends_at, 'Visit: '.$home->address, $home->address, "With {$home->host}. Change or cancel: {$one->link()}", $one->sequence, $one->status === 'asked' ? 'TENTATIVE' : 'CONFIRMED');
        }

        foreach ($this->working($user) as $role) {
            foreach ($this->times->of($user, $role, $from, $to) as $one) {
                $events["open-{$one->id}"] = CalendarFile::event("open-{$one->id}", $one->start, $one->end, 'Open home: '.$one->home->fullAddress, $one->home->fullAddress, 'Run it: '.url("/inspections/open/{$one->id}"));
            }

            foreach (Booking::query()->ranBy($user, $role)->where('is_private', true)->whereIn('status', ['asked', 'booked'])->whereBetween('starts_at', [$from, $to])->get() as $one) {
                $home = $this->times->home($one->listing_id);
                $home === null || $events["show-{$one->id}"] = CalendarFile::event("show-{$one->id}", $one->starts_at, $one->ends_at, ($one->status === 'asked' ? 'To confirm: ' : 'Private visit: ').$home->fullAddress, $home->fullAddress, implode(', ', array_filter([$one->name, $one->phone, $one->email])), $one->sequence, $one->status === 'asked' ? 'TENTATIVE' : 'CONFIRMED');
            }
        }

        return CalendarFile::file('PUBLISH', array_values($events), 'Social Real Estate');
    }

    /** @return list<RoleContext> only roles they hold now, so the calendar of someone who left is empty */
    private function working(User $user): array
    {
        return array_values(array_filter($this->roles->all($user), fn (RoleContext $one): bool => $one->approved && in_array($one->role, [Role::Agent, Role::PropertyManager, Role::Agency], true)));
    }
}
