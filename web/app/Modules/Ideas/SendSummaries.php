<?php

declare(strict_types=1);

namespace App\Modules\Ideas;

use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Platform\Roles\StaffArea;
use Illuminate\Console\Command;

/** A short email for the people HQ chose: what came in, what was fixed, and what comes first. */
final class SendSummaries extends Command
{
    protected $signature = 'ideas:summary';

    protected $description = 'Email the summary of ideas, issues and faults to the people HQ chose';

    public function handle(Notifier $notifier): int
    {
        foreach (Summary::query()->with('user')->get() as $one) {
            // Someone who left the team gets nothing more.
            if (! $one->user->is_staff || $one->user->staff_areas !== null && ! in_array(StaffArea::Ideas->value, $one->user->staff_areas, true)) {
                $one->delete();

                continue;
            }

            if ($one->isDue()) {
                $this->send($one, $notifier);
                $one->update(['sent_at' => now()]);
            }
        }

        return self::SUCCESS;
    }

    private function send(Summary $to, Notifier $notifier): void
    {
        $since = $to->sent_at ?? now()->subDays($to->every)->toImmutable();
        $came = Idea::query()->toBase()->where('created_at', '>=', $since)->selectRaw('kind, count(*) as total')->groupBy('kind')->pluck('total', 'kind');
        $live = Idea::query()->whereNull('first_id')->where('step', Step::Live->value)->where('stepped_at', '>=', $since)->count();
        $back = Idea::query()->whereNull('first_id')->whereNotNull('back_at')->count();
        $open = Idea::query()->whereNull('first_id')->whereIn('step', ['new', 'looking', 'planned', 'building']);
        // Security is only a number here. More people read an email than may read the report.
        $first = (clone $open)->where('kind', '<>', 'security')->whereNotNull('score')->orderByDesc('score')->orderBy('id')->limit(5)->get();
        $safe = (clone $open)->where('kind', 'security')->count();
        $new = (clone $open)->whereNull('score')->count();
        $many = fn (int $total, string $one, string $more): string => $total.' '.($total === 1 ? $one : $more);
        $lines = array_values(array_filter([
            'New: '.$many((int) ($came['idea'] ?? 0), 'idea', 'ideas').', '.$many((int) ($came['issue'] ?? 0), 'issue', 'issues').' and '.$many((int) ($came['fault'] ?? 0), 'fault', 'faults').' that our monitor found.',
            'Fixed and live: '.$many($live, 'thing', 'things').'.',
            $back > 0 ? $many($back, 'thing', 'things').' came back after a fix.' : null,
            $new > 0 ? $many($new, 'one', 'ones').' without a score.' : null,
            $safe > 0 ? $many($safe, 'security report', 'security reports').' open. Only people who look after the platform can read them.' : null,
        ]));
        $title = 'Ideas and issues: '.($first->isEmpty() ? 'nothing waits' : $many($first->count(), 'thing', 'things').' to do first');
        $notifier->tell($to->user, new Alert(AlertKind::Work, 'ideas.summary.'.now()->toDateString(), $title, $lines[0], '/admin/ideas', new Letter($title, $title, $to->user->firstName(), $lines, button: 'Make the work pack', link: url('/admin/ideas/pack?top=1'), items: array_values($first->map(fn (Idea $idea): array => ['title' => "{$idea->score}. {$idea->title}", 'text' => (string) $idea->score_why, 'link' => url("/admin/ideas/{$idea->id}")])->all()), key: 'ideas.summary')));
    }
}
