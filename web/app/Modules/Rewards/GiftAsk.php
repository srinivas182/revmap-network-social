<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $listing_id
 * @property string $token the way in for the seller, also without an account
 * @property string|null $email typed by HQ, or from the invitation of the agent
 * @property int|null $account_id the group that the seller chose
 * @property string|null $wish a group that is not on SRE yet, in the words of the seller
 * @property string|null $name the seller wants the group to know it
 * @property bool $by_phone SRE wrote it down after a call
 * @property CarbonImmutable|null $asked_at
 * @property int $reminders
 * @property CarbonImmutable|null $chosen_at
 * @property CarbonImmutable|null $given_at
 */
final class GiftAsk extends Model
{
    protected $guarded = [];

    protected $attributes = ['reminders' => 0, 'by_phone' => false];

    protected function casts(): array
    {
        return ['by_phone' => 'boolean', 'asked_at' => 'immutable_datetime', 'chosen_at' => 'immutable_datetime', 'given_at' => 'immutable_datetime'];
    }

    /** SRE has something to do: nobody to ask, no answer after the reminders, a choice to agree to, or a group to invite. */
    public function needsPerson(): bool
    {
        return $this->asked_at === null || $this->chosen_at !== null || $this->wish !== null || $this->reminders >= count(Gifts::REMIND);
    }

    public function state(): string
    {
        return match (true) {
            $this->chosen_at !== null => 'chosen', $this->wish !== null => 'wish', $this->asked_at === null => 'nobody', $this->reminders >= count(Gifts::REMIND) => 'silent', default => 'asked',
        };
    }
}
