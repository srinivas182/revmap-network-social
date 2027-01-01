<?php

declare(strict_types=1);

namespace App\Modules\Stays;

use App\Platform\Features\Features;
use App\Platform\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** For SRE: what an owner pays for a home a week, and when. */
final readonly class PricesController
{
    private const FIELDS = ['one' => 'stays.week-one', 'two' => 'stays.week-two', 'six' => 'stays.week-six', 'featured' => 'stays.feature-week', 'weeks' => 'stays.pay-weeks', 'free' => 'stays.free-weeks', 'months' => 'stays.year-months', 'hide' => 'stays.hide-days'];

    public function __construct(private Settings $settings, private Fees $fees) {}

    public function index(Features $features): Response
    {
        return Inertia::render('stays/prices', [
            'prices' => array_map(fn (string $key): int => (int) $this->settings->real($key), self::FIELDS),
            'usual' => array_map(fn (string $key): int => (int) $this->settings->definition($key)->default, self::FIELDS),
            'isOn' => $features->enabled('stays.fee'),
            'numbers' => ['live' => Stay::query()->where('status', 'live')->count(), 'paying' => Plan::query()->where('status', 'active')->whereHas('stay', fn ($stay) => $stay->where('status', 'live'))->count(), 'free' => Plan::query()->where('status', 'free')->whereHas('stay', fn ($stay) => $stay->where('status', 'live'))->count(), 'featured' => Stay::query()->where('status', 'live')->where('featured_until', '>', Nights::today()->toDateString())->count()],
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $input = $request->validate(
            array_map(fn (string $key): array => $this->settings->definition($key)->validationRules(), self::FIELDS),
            ['*.required' => 'Write a number.', '*.integer' => 'Write a whole number.', '*.min' => 'At least :min.', '*.max' => 'At most :max.'],
        );

        // More homes never cost more for each, and a better place is never cheaper than a normal one.
        $wrong = array_filter([
            'two' => $input['two'] > $input['one'] ? 'Not more than the price for one home.' : null,
            'six' => $input['six'] > $input['two'] ? 'Not more than the price for 2 to 5 homes.' : null,
            'featured' => $input['featured'] <= $input['one'] ? 'More than the price for one home.' : null,
        ]);

        if ($wrong !== []) {
            return back()->withErrors($wrong);
        }

        $told = DB::transaction(fn (): int => $this->fees->raised(function () use ($input): void {
            foreach (self::FIELDS as $name => $key) {
                $this->settings->set($key, (int) $input[$name], 'Changed on the page of the stays prices');
            }
        }));

        return back()->with('message', 'Saved. It counts from the next payment of each owner.'.($told > 0 ? ' '.($told === 1 ? 'One owner reads' : "{$told} owners read").' now that the price goes up.' : ''));
    }
}
