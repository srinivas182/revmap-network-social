<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Models\User;
use App\Modules\Assistant\Contracts\AiDesk;
use App\Modules\Assistant\Contracts\CreditGifts;
use App\Modules\Assistant\Contracts\Listener;
use App\Modules\Assistant\Contracts\Task;
use App\Modules\Assistant\Contracts\WebLook;
use App\Modules\Assistant\Contracts\Writer;
use App\Platform\Features\Feature;
use App\Platform\Features\Features;
use App\Platform\Modules\MenuItem;
use App\Platform\Modules\Module;
use App\Platform\Roles\CurrentRole;
use App\Platform\Roles\Role;
use App\Platform\Roles\RoleContext;
use App\Platform\Roles\StaffArea;
use App\Platform\Settings\SettingDefinition;
use App\Platform\Settings\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;

final class AssistantModule extends Module
{
    public function key(): string
    {
        return 'assistant';
    }

    public function name(): string
    {
        return 'AI assistant';
    }

    public function description(): string
    {
        return 'Answers questions, drafts words for people to check, and counts credits.';
    }

    public function isCore(): bool
    {
        return true;
    }

    public function features(): array
    {
        return [
            new Feature('assistant.tools', 'AI tools for agents and agencies', 'Draft with AI, Improve with AI and the credits page. Needs the Anthropic key in Integrations.'),
            new Feature('assistant.anything', 'Ask SRE answers any question', 'With the Anthropic key it also gives general information, on tax, loans and law too, and says that it is general and not advice. Our own pages still come first.'),
            new Feature('assistant.calls', 'Ask SRE books calls', 'A visitor can book a call from any page. The lead goes to one person: the agent of the home, of the page or of the link. Shows My assistant to members. Needs enquiries and leads.'),
            new Feature('assistant.voice', 'Speak to Ask SRE', 'A microphone in the chat. OpenAI turns the sound into words, and the person reads them before they send them. Needs the OpenAI key in Integrations. The privacy policy must name it first.'),
            new Feature('assistant.ask', 'Ask SRE', 'A button on every page that finds homes and answers questions. It also works without the Anthropic key, with ready answers only.'),
        ];
    }

    public function settings(): array
    {
        return [
            new SettingDefinition('assistant.model', 'AI model', 'The exact model name from the Claude Console.', 'text', 'claude-sonnet-5-6'),
            new SettingDefinition('assistant.follow-model', 'Move to a newer AI model by itself', 'Once a day we look for a newer one of the same kind, and use it after it passed a test question.', 'boolean', true),
            new SettingDefinition('assistant.free-agency', 'Free credits each month for an agency', 'Shared by everyone in the agency.', 'integer', 100, ['min:0', 'max:100000']),
            new SettingDefinition('assistant.free-person', 'Free credits each month for an agent alone', 'For agents who are not in an agency.', 'integer', 30, ['min:0', 'max:100000']),
            new SettingDefinition('assistant.free-daily', 'Free AI answers a day that SRE pays for', 'After this many, search and Ask SRE still work, without AI.', 'integer', 2000, ['min:0', 'max:10000000']),
            new SettingDefinition('assistant.month-limit', 'Most that free AI help may cost each month (US dollars)', 'At this amount AI stops until next month. Search and Ask SRE still work, without AI.', 'integer', 100, ['min:0', 'max:100000']),
            new SettingDefinition('assistant.price-in', 'Price of a million words in (US cents)', 'From the price page of the Claude Console, for the model above. The console calls them input tokens.', 'integer', 200, ['min:0', 'max:100000']),
            new SettingDefinition('assistant.price-out', 'Price of a million words out (US cents)', 'The console calls them output tokens.', 'integer', 1000, ['min:0', 'max:100000']),
            new SettingDefinition('assistant.voice-model', 'Voice: model', 'The exact name from the OpenAI pages. It turns speech into words.', 'text', 'gpt-transcribe'),
            new SettingDefinition('assistant.voice-limit', 'Voice: most it may cost each month (US dollars)', 'At this amount the microphone goes away until next month. Typing still works.', 'integer', 20, ['min:0', 'max:10000']),
            new SettingDefinition('assistant.voice-price', 'Voice: price of 100 minutes (US cents)', 'From the price page of OpenAI, for the model above.', 'integer', 45, ['min:0', 'max:100000']),
            new SettingDefinition('assistant.voice-australia', 'Voice: use the Australian address of OpenAI', 'Only for a key from an OpenAI project that was made with Australia as its region. OpenAI then stores in Australia, but may still work on the sound elsewhere.', 'boolean', false),
            new SettingDefinition('assistant.keep-calls', 'Keep personal details of booked calls for this many months', 'After that, only the numbers stay.', 'integer', 24, ['min:3', 'max:84']),
            new SettingDefinition('assistant.keep-days', 'Keep questions to Ask SRE for this many days', 'Then they are removed.', 'integer', 90, ['min:7', 'max:730']),
            ...array_map(fn (string $group): SettingDefinition => new SettingDefinition("assistant.may-{$group}", 'Ask SRE: '.AdminAnswersController::GROUPS[$group], 'Easier to change on the page What people ask.', 'text', $group === 'workers' ? 'homes,home,prices,help,work' : 'homes,home,prices,help', ['regex:/^((homes|home|prices|help|work)(,|$))*$/']), array_keys(AdminAnswersController::GROUPS)),
            ...array_map(fn (Task $task): SettingDefinition => new SettingDefinition($task->setting(), "{$task->label()}: credits", 'How many credits one use takes.', 'integer', $task->usualCost(), ['min:0', 'max:1000']), Task::paid()),
        ];
    }

    public function skills(): string
    {
        return OfficeSkills::class;
    }

    public function menuFor(RoleContext $role): array
    {
        if ($role->role === Role::Admin) {
            return [new MenuItem('AI and credits', '/admin/ai', 'ai', 22, StaffArea::Assistant)];
        }

        $features = app(Features::class);
        $items = $features->enabled('assistant.calls', auth()->user()) ? [new MenuItem('My assistant', '/my-assistant', 'assistant', 14)] : [];

        if ($features->enabled('assistant.tools', auth()->user())) {
            $items[] = new MenuItem('AI credits', '/ai-credits', 'ai', 60);
        }

        return $items;
    }

    public function listeners(): array
    {
        return ['billing.paid' => [OnPaid::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function commands(): array
    {
        return [ReturnLost::class, ForgetAnswers::class, RemindCalls::class, FollowModel::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('assistant:return-lost')->everyTenMinutes()->onOneServer();
        $schedule->command('assistant:calls')->everyFiveMinutes()->withoutOverlapping(10)->onOneServer();
        $schedule->command('assistant:model')->dailyAt('04:20')->timezone('Australia/Melbourne')->onOneServer();
        $schedule->command('assistant:forget')->dailyAt('03:40')->timezone('Australia/Melbourne')->onOneServer();
    }

    public function bindings(): array
    {
        return [Writer::class => ClaudeWriter::class, AiDesk::class => Credits::class, Listener::class => OpenAiListener::class, CreditGifts::class => Gifts::class, WebLook::class => ClaudeSearch::class];
    }

    public function answers(): string
    {
        return WorkAnswers::class;
    }

    public function boot(): void
    {
        RateLimiter::for('ask', function (Request $request): array {
            $who = 'ask|'.($request->user()?->getAuthIdentifier() ?? $request->ip());

            return [Limit::perMinute(12)->by($who), Limit::perDay(200)->by("{$who}|day")];
        });
        RateLimiter::for('voice', function (Request $request): array {
            $who = 'voice|'.($request->user()?->getAuthIdentifier() ?? $request->ip());

            return [Limit::perMinute(8)->by($who), Limit::perDay($request->user() === null ? 30 : 150)->by("{$who}|day")];
        });
        Inertia::share('assistantVoice', fn (): bool => app(Features::class)->enabled('assistant.ask', auth()->user()) && app(Voice::class)->isOn(auth()->user()));
        Inertia::share('assistantCalls', fn (): bool => app(Features::class)->enabled('assistant.ask', auth()->user()) && app(Features::class)->enabled('assistant.calls', auth()->user()));
        Inertia::share('myCredits', function (): ?array {
            $user = auth()->user();
            $role = app(CurrentRole::class)->get();
            $credits = app(Credits::class);

            // Everyone sees the strip, also before the key of the AI service is there: the credits wait for them.
            if (! $user instanceof User || $role === null || ! app(Features::class)->enabled('assistant.tools', $user)) {
                return null;
            }

            $on = $credits->isOn($user);

            if ($role->role === Role::Admin) {
                return $role->can(StaffArea::Assistant) ? ['left' => 0, 'used' => (int) ceil($credits->spentCents()), 'all' => (int) app(Settings::class)->get('assistant.month-limit') * 100, 'on' => $on, 'isMoney' => true] : null;
            }

            return Cache::remember("credits:{$user->id}:{$role->agencyId}", 30, function () use ($credits, $user, $role): array {
                $purse = $credits->purse($user, $role->agencyId);
                $used = $credits->used($purse);

                return ['left' => $purse->free + $purse->extra, 'used' => $used, 'all' => $purse->free + $purse->extra + $used, 'isMoney' => false];
            }) + ['on' => $on];
        });
        Inertia::share('assistant', fn (): bool => app(Features::class)->enabled('assistant.ask', auth()->user()));
    }

    public function today(): string
    {
        return AssistantToday::class;
    }

    public function overview(): string
    {
        return AssistantOverview::class;
    }
}
