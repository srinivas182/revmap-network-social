<?php

declare(strict_types=1);

namespace App\Modules\People;

use App\Models\User;
use App\Modules\People\Contracts\Signatures;

final readonly class SignatureMaker implements Signatures
{
    public const LOOKS = ['photo', 'brand', 'plain'];

    public const LINKS = ['website' => 'Website', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'tiktok' => 'TikTok'];

    public function __construct(private Showcase $showcase) {}

    public function of(int $userId): ?array
    {
        $user = User::query()->find($userId);

        return $user === null ? null : $this->make($user, AgentProfile::query()->findOrNew($userId));
    }

    /** @return array{look: string, closing: string, name: string, title: string, line: string|null, phone: string|null, email: string, address: string|null, calendar: string|null, photo: string|null, logo: string|null, colour: string, agency: string|null, links: array<string, string>}|null */
    public function make(User $user, AgentProfile $profile, bool $always = false): ?array
    {
        $choice = $profile->signature ?? ['look' => 'photo', 'closing' => 'Kind regards', 'on' => true];

        if (! $choice['on'] && ! $always) {
            return null;
        }

        $roles = Membership::query()->with('agency:id,name')->where(['user_id' => $user->id, 'status' => 'active'])->orderBy('id')->get();
        // The work someone does here says more in an email than that they are a member.
        $first = $roles->first(fn (Membership $one): bool => in_array($one->role, Address::WORK, true)) ?? $roles->first();
        $agency = $first?->agency;
        $brand = $agency === null ? null : AgencyProfile::query()->find($agency->id);
        $picture = fn (?string $path): ?string => $path === null ? null : url($path);

        return [
            'look' => $choice['look'], 'closing' => $choice['closing'], 'name' => $user->name, 'title' => $first?->role->label() ?? 'Social Real Estate', 'line' => $profile->headline,
            'phone' => $profile->phone, 'email' => $user->email, // Where a private person lives never stands under an email.
            'address' => $first !== null && in_array($first->role, Address::WORK, true) ? $profile->address ?? $brand?->address : null, 'calendar' => $profile->calendar_link,
            'photo' => $picture($this->showcase->address($profile->photo, 's')), 'logo' => $agency === null ? asset('brand/email-logo-light.png') : $picture($this->showcase->address($brand?->logo, 's')), 'colour' => $brand->colour ?? '#0d6efd', 'agency' => $agency?->name, 'links' => $profile->links ?? [],
        ];
    }
}
