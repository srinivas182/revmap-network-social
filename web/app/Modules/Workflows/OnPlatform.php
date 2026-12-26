<?php

declare(strict_types=1);

namespace App\Modules\Workflows;

use App\Models\User;
use App\Modules\Listings\Contracts\HomesToPublish;
use App\Platform\Events\RecordedEvent;
use App\Platform\Roles\Role;

/** Something happened on the platform: the workflows of people at SRE may start. */
final readonly class OnPlatform
{
    public function __construct(private HomesToPublish $homes, private Start $start) {}

    public function handle(RecordedEvent $event): void
    {
        $found = $this->facts($event->name, $event->payload);

        if ($found === null) {
            return;
        }

        [$trigger, $source, $title, $link, $about] = $found;

        foreach (Workflow::query()->with('user')->where(['is_on' => true, 'trigger' => $trigger, 'role' => Role::Admin->value])->get() as $flow) {
            $this->start->run($flow, $source, ['title' => $title(), 'link' => $link], $about);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{string, string, \Closure(): string, string, int|null}|null
     */
    private function facts(string $name, array $data): ?array
    {
        $who = fn (?int $id): string => (string) (User::query()->whereKey($id)->value('name') ?? 'Someone');

        return match (true) {
            $name === 'people.role-changed' && $data['status'] === 'active' => ['sre.joined', "joined.{$data['membership_id']}", fn (): string => $who($data['user_id']).' starts as '.(Role::tryFrom($data['role'])?->label() ?? 'member'), "/admin/people/{$data['user_id']}", (int) $data['user_id']],
            $name === 'listing.changed' && in_array('status', $data['fields'], true) && in_array($data['status'], ['active', 'sold'], true) => [$data['status'] === 'active' ? 'sre.live' : 'sre.sold', "home.{$data['listing_id']}.{$data['status']}", fn (): string => ($this->homes->addresses([$data['listing_id']])[$data['listing_id']] ?? 'A home').($data['status'] === 'active' ? ' is live' : ' is sold'), '/admin/listings', null],
            $name === 'billing.paid' => ['sre.paid', "paid.{$data['bill']}", fn (): string => $who($data['user_id'] ?? $data['by']).' bought '.($data['lines'][0]['name'] ?? 'something'), '/admin/money', ($data['user_id'] ?? $data['by']) === null ? null : (int) ($data['user_id'] ?? $data['by'])],
            $name === 'idea.came' => ['sre.idea', "idea.{$data['idea_id']}", fn (): string => 'A new idea or problem came in', '/admin/ideas', null],
            default => null,
        };
    }
}
