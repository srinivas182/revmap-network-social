<?php

declare(strict_types=1);

namespace App\Modules\Rewards;

use App\Models\User;
use App\Modules\Billing\Contracts\Receipt;
use App\Modules\Billing\Contracts\Receipts;
use App\Modules\Listings\Contracts\OpenTimes;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Modules\Sharing\Contracts\Brought;
use App\Modules\Sharing\Contracts\ShareTrail;
use App\Platform\Events\EventRecorder;
use App\Platform\Settings\Settings;
use App\Platform\Support\Cents;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Turns money that came in into rewards. Every cent goes somewhere, and every reward says why. */
final class Engine
{
    public function __construct(private readonly Receipts $receipts, private readonly ShareTrail $trail, private readonly AgencyDirectory $directory, private readonly OpenTimes $homes, private readonly Checks $checks, private readonly Settings $settings, private readonly Notifier $notifier, private readonly EventRecorder $events, private readonly Books $books) {}

    /** The part of one line that a rule divides, in cents. */
    public function base(RewardRule $rule, int $net, ?int $social): int
    {
        $part = intdiv($net * ($social ?? 100 * (int) $this->settings->get('rewards.social')) + 5000, 10000);

        return match ($rule->part) {
            'social' => $part, 'fee' => $net - $part, default => $net,
        };
    }

    /**
     * Who introduced the customer, and who introduced them.
     *
     * @return array<int, User> level => person
     */
    public function chain(Receipt $receipt): array
    {
        $buyer = $receipt->userId === null ? null : User::query()->find($receipt->userId);
        $owner = $receipt->agencyId === null ? null : User::query()->find($this->directory->owner($receipt->agencyId));
        // The agent's own introducer first. Someone who came with the agency has the introducer of the agency.
        $next = $buyer->introduced_by ?? $owner?->introduced_by;
        $chain = [];

        while ($next !== null && count($chain) < 3) {
            $person = User::query()->find($next);

            // Two people who introduced each other cannot both earn from one another.
            if ($person === null || $person->closes_at !== null || $person->id === $buyer?->id || in_array($person->id, array_map(fn (User $one): int => $one->id, $chain), true)) {
                break;
            }

            $chain[count($chain) + 1] = $person;
            $next = $person->introduced_by;
        }

        return $chain;
    }

    public function receive(Receipt $receipt): void
    {
        // A boost raises the bonus of a home, so the same rules divide it.
        $kind = $receipt->kind === 'boost' ? 'listing' : $receipt->kind;
        $rules = RewardRule::query()->where(['status' => 'live', 'kind' => $kind])->orderBy('id')->get();
        $chain = $rules->isEmpty() ? [] : $this->chain($receipt);
        $first = $rules->isEmpty() ? null : $this->receipts->firstPaid($receipt->payerId, $receipt->kind);

        foreach ($receipt->lines as $line) {
            foreach ($rules as $rule) {
                $base = $this->base($rule, $line['net'], $line['social']);

                if ($base < 1) {
                    continue;
                }

                $home = $kind === 'listing' && $line['subject'] !== null ? $this->homes->home($line['subject']) : null;

                if (! $rule->read()->fits($home?->fullAddress)) {
                    continue;
                }

                $source = Source::query()->createOrFirst(['line_id' => $line['id'], 'rule_id' => $rule->id], ['bill_id' => $receipt->billId, 'kind' => $kind, 'subject_id' => $line['subject'], 'about' => mb_substr($home === null ? $line['product'] : "{$line['product']}, {$home->fullAddress}", 0, 200), 'payer_id' => $receipt->payerId, 'user_id' => $receipt->userId, 'agency_id' => $receipt->agencyId, 'amount' => $base, 'paid_at' => $receipt->at]);

                if ($source->wasRecentlyCreated) {
                    $this->share($source, $rule->read(), $chain, $receipt, $first);
                }
            }
        }

        $this->changed($receipt);
        collect($receipt->lines)->pluck('subject')->filter()->unique()->each(fn (int $home) => $kind === 'listing' ? $this->bonus($home) : null);
    }

    /** @param array<int, User> $chain */
    private function share(Source $source, Terms $terms, array $chain, Receipt $receipt, ?CarbonImmutable $first): void
    {
        $over = $terms->months !== null && $first !== null && $receipt->at->gte($first->addMonthsNoOverflow($terms->months));
        $due = $this->due($source, $terms);

        foreach (Cents::divide($source->amount, $terms->shares) as $key => $cents) {
            $who = Who::from($key);
            $person = $who->level() === 0 || $over ? null : ($chain[$who->level()] ?? null);
            [$status, $why] = match (true) {
                $who === Who::Sre => ['kept', 'The part of Social Real Estate.'],
                $who === Who::Sharer => ['waiting', 'Divided when the home is sold.'],
                $over => ['kept', "The {$terms->months} months after the first payment are over."],
                $person === null => ['kept', 'Nobody introduced them, or that account is closed.'],
                $who === Who::Introducer => ['waiting', "You introduced {$receipt->payer}."],
                default => ['waiting', 'Someone you introduced brought this customer.'],
            };
            $source->rewards()->create(['who' => $who, 'user_id' => $person?->id, 'share' => $terms->shares[$key], 'amount' => $cents, 'status' => $status, 'why' => [$why], 'ready_on' => $status === 'waiting' ? $due : null]);
        }
    }

    /** Money went back, a bank asks for it, or that ended. Safe to run again: it always looks at how things are now. */
    public function changed(Receipt $receipt): void
    {
        foreach (Source::query()->where('bill_id', $receipt->billId)->lockForUpdate()->get() as $source) {
            $was = $source->back;
            $source->update(['back' => $receipt->total === 0 ? 0 : intdiv($source->amount * $receipt->back + intdiv($receipt->total, 2), $receipt->total), 'is_disputed' => $receipt->isDisputed]);
            $this->settle($source);
            [$code, $words] = match (true) {
                $source->back !== $was => ['back', 'The customer got money back'], $source->is_disputed => ['check', 'A bank asks for the payment back'], default => ['in', 'Paid'],
            };
            $this->books->post($source, $code, $words);
        }
    }

    /** Takes the same part of a refund from everyone, to the cent. */
    private function settle(Source $source): void
    {
        $all = $source->rewards()->with(['user', 'source'])->where('status', '<>', 'divided')->lockForUpdate()->get();
        $parts = Cents::divide($source->back, $all->pluck('amount', 'id')->all());

        foreach ($all as $reward) {
            $reward->back = $parts[$reward->id] ?? 0;

            if ($reward->status !== 'kept' && $reward->left() === 0 && $reward->status !== 'cancelled') {
                $reward->fill(['before' => $reward->status, 'status' => 'cancelled', 'reason' => 'The customer got the money back.']);
                $this->tell($reward, 'cancelled');
            } elseif ($reward->before !== null && $reward->left() > 0) {
                $reward->fill(['status' => $reward->before, 'before' => null, 'reason' => null]);
            }

            if ($source->is_disputed && in_array($reward->status, ['waiting', 'ready'], true) && $reward->user_id !== null) {
                $reward->fill(['status' => 'check', 'flags' => array_values(array_unique([...$reward->flags, 'disputed']))]);
            } elseif (! $source->is_disputed && in_array('disputed', $reward->flags, true)) {
                // Everything is looked at again the next time the clock runs.
                $reward->fill(['flags' => array_values(array_diff($reward->flags, ['disputed'])), 'status' => $reward->status === 'check' ? 'waiting' : $reward->status]);
            }

            $reward->save();
        }
    }

    public function due(Source $source, Terms $terms): ?CarbonImmutable
    {
        if ($terms->release === 'paid') {
            return $source->paid_at->addDays($terms->days);
        }

        $home = DB::table('reward_homes')->where('listing_id', $source->subject_id)->first();

        return $home === null || ($terms->release === 'sold' && ! $home->is_sold) ? null : CarbonImmutable::parse($home->ended_at)->max($source->paid_at)->addDays($terms->days);
    }

    /** The home was sold, let, taken off, or is back on the market. */
    public function moved(int $listingId, string $status): void
    {
        $sold = in_array($status, ['sold', 'let'], true);
        $ended = $sold || in_array($status, ['off_market', 'withdrawn'], true);
        $now = DB::table('reward_homes')->where('listing_id', $listingId)->first();

        if ($ended ? $now !== null && (bool) $now->is_sold === $sold : $now === null) {
            return;
        }

        $ended ? DB::table('reward_homes')->updateOrInsert(['listing_id' => $listingId], ['is_sold' => $sold, 'ended_at' => now()]) : DB::table('reward_homes')->where('listing_id', $listingId)->delete();

        foreach (Source::query()->with('rule')->where(['kind' => 'listing', 'subject_id' => $listingId])->get() as $source) {
            $source->rewards()->where('status', 'waiting')->update(['ready_on' => $this->due($source, $source->rule->read())]);
        }
    }

    /** What is due now. Runs by the clock. */
    public function run(): int
    {
        $done = 0;

        foreach (Reward::query()->where('status', 'waiting')->where('ready_on', '<=', now())->orderBy('id')->limit(2000)->pluck('id') as $id) {
            rescue(function () use ($id, &$done): void {
                DB::transaction(function () use ($id): void {
                    $reward = Reward::query()->with(['source.rule', 'user'])->where('status', 'waiting')->whereKey($id)->lockForUpdate()->first();
                    $reward === null || ($reward->who === Who::Sharer && $reward->user_id === null ? $this->divide($reward) : $this->finish($reward));
                });
                $done++;
            });
        }

        // A home that never sold. The part for people who shared stays with SRE.
        foreach (Reward::query()->with('source.rule')->where('status', 'waiting')->whereNull('ready_on')->where('created_at', '<', now()->subDays(30))->lazyById(200) as $reward) {
            if ($reward->source->paid_at->addDays($reward->source->rule->read()->wait)->isPast()) {
                DB::transaction(function () use ($reward): void {
                    $reward->update(['status' => 'kept', 'why' => ['The home was not sold in time.']]);
                    $this->books->post($reward->source, 'kept', 'The home was not sold in time');
                });
            }
        }

        return $done;
    }

    /** Divides the part for people who shared. */
    public function divide(Reward $pot): void
    {
        $source = $pot->source;
        $terms = $source->rule->read();
        $home = (int) $source->subject_id;
        $brought = $this->trail->forHome($home);
        $team = $terms->agency || $source->agency_id === null ? [] : array_keys($this->directory->everyone($source->agency_id));
        $found = Credit::divide($terms, $brought, $team);

        if ($found === []) {
            $asked = array_filter($brought, fn (Brought $one): bool => $one->step !== 'opened' && Credit::divide(Terms::from([...$terms->toArray(), 'credit' => 'work', 'points' => Terms::POINTS]), [$one], $team) !== []) !== [];
            // Nobody loses a reward because an agent forgot to say who bought it.
            $holds = $asked && $terms->credit === 'buyer' && $pot->decided_by === null;
            $holds ? $pot->update(['status' => 'check', 'flags' => ['buyer'], 'why' => ['People came through shared links, but nobody is marked as the buyer.']]) : $pot->update(['status' => 'kept', 'flags' => [], 'why' => [$brought === [] ? 'Nobody came through a shared link.' : 'Nobody who shared brought '.($terms->credit === 'buyer' ? 'the buyer.' : 'anyone who counts.')]]);
            $this->books->post($source, $holds ? 'check' : 'kept', $holds ? 'Nobody is marked as the buyer' : 'Nobody earned the part for sharing');

            return;
        }

        $pot->update(['status' => 'divided', 'flags' => []]);

        foreach (Cents::divide($pot->amount, array_map(fn (array $one): int => $one['weight'], $found)) as $user => $cents) {
            $part = $source->rewards()->create(['parent_id' => $pot->id, 'who' => Who::Sharer, 'user_id' => $user, 'share' => intdiv($pot->share * $cents, max(1, $pot->amount)), 'amount' => $cents, 'status' => 'waiting', 'why' => $found[$user]['why'], 'ready_on' => now()]);
            $this->finish($part->load(['user', 'source.rule']), $found[$user]['own'], $found[$user]['people']);
        }

        $this->settle($source);
        $this->books->post($source, 'ready', 'Divided among people who shared');
        $this->bonus($home);
    }

    /** @param list<int> $people */
    private function finish(Reward $reward, bool $own = false, array $people = []): void
    {
        $source = $reward->source;
        $flags = $reward->decided_by === null ? $this->checks->look($reward, $source, $own, $people) : [];
        $check = $flags !== [] || ($reward->decided_by === null && $source->rule->read()->needsCheck($reward->left()));
        $reward->update(['flags' => $flags, 'status' => $check ? 'check' : 'ready', 'ready_at' => $check ? null : now()]);
        // The parts of one home are written together, when all of them are known.
        $reward->parent_id === null && $this->books->post($source, $check ? 'check' : 'ready', $check ? 'A person at SRE looks at it' : 'Ready');
        $check || $this->tell($reward, 'ready');
    }

    /** A person at SRE said yes or no. */
    public function decide(Reward $reward, bool $ok, string $reason, User $by): void
    {
        DB::transaction(function () use ($reward, $ok, $reason, $by): void {
            $reward = Reward::query()->with(['source', 'user'])->where('status', 'check')->lockForUpdate()->findOrFail($reward->id);
            $reward->fill(['decided_by' => $by->id, 'decided_at' => now(), 'reason' => $reason]);

            if ($reward->who === Who::Sharer && $reward->user_id === null) {
                // Look again who bought it. With no answer it stays with SRE.
                $ok ? $this->divide(tap($reward)->save()) : $this->keep($reward, $by);

                return;
            }

            $reward->fill($ok ? ['status' => 'ready', 'ready_at' => now()] : ['status' => 'cancelled'])->save();
            $this->books->post($reward->source, $ok ? 'ready' : 'cancelled', $ok ? 'Agreed' : 'Not agreed', $by->id);
            $this->tell($reward, $ok ? 'ready' : 'cancelled');
        });
    }

    /** The member did not agree with a no, and someone looked again. */
    public function again(Reward $reward, bool $ok, string $reason, User $by): void
    {
        DB::transaction(function () use ($reward, $ok, $reason, $by): void {
            $reward = Reward::query()->with(['source', 'user'])->where('status', 'cancelled')->whereNotNull('asked_at')->whereNull('asked_done_at')->lockForUpdate()->findOrFail($reward->id);
            $reward->fill(['asked_done_at' => now(), 'decided_by' => $by->id, 'decided_at' => now(), 'reason' => $reason, ...($ok ? ['status' => 'ready', 'ready_at' => now()] : [])])->save();
            $ok && $this->books->post($reward->source, 'ready', 'Agreed after a second look', $by->id);
            $this->tell($reward, $ok ? 'ready' : 'stays');
        });
    }

    private function keep(Reward $pot, User $by): void
    {
        $pot->fill(['status' => 'kept', 'flags' => []])->save();
        $this->books->post($pot->source, 'kept', 'Nobody earned the part for sharing', $by->id);
    }

    /** What is set aside now for people who share this home, shown on its card. */
    public function bonus(int $listingId): void
    {
        $cents = (int) Reward::query()->join('reward_sources', 'reward_sources.id', '=', 'source_id')->where(['reward_sources.kind' => 'listing', 'subject_id' => $listingId, 'who' => Who::Sharer->value, 'status' => 'waiting'])->whereNull('parent_id')->sum(DB::raw('rewards.amount - rewards.back'));
        $this->events->record(new BonusChanged($listingId, intdiv($cents, 100)));
    }

    private function tell(Reward $reward, string $what): void
    {
        $user = $reward->user;

        if ($user === null) {
            return;
        }

        $money = Reward::money($what === 'ready' ? $reward->left() : $reward->amount);
        [$title, $words] = $what === 'stays' ? ["We looked again at your reward of {$money}", (string) $reward->reason] : ($what === 'ready' ? ["You earned {$money}", "From {$reward->source->about}. You can see why on your rewards page."] : ["A reward of {$money} is cancelled", (string) $reward->reason]);
        $this->notifier->tell($user, new Alert(AlertKind::Reward, "reward.{$reward->id}.{$what}", $title, $words, '/rewards', new Letter($title, $title, $user->firstName(), [$words], button: 'See my rewards', link: url('/rewards'), note: $what === 'ready' ? null : 'Do you think this is not right? Answer this email.', key: 'money.reward')));
    }
}
