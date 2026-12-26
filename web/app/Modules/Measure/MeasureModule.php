<?php

declare(strict_types=1);

namespace App\Modules\Measure;

use App\Platform\Modules\Module;
use App\Platform\Settings\SettingDefinition;
use Inertia\Inertia;

final class MeasureModule extends Module
{
    public function key(): string
    {
        return 'measure';
    }

    public function name(): string
    {
        return 'Visitor numbers with Google and Meta';
    }

    public function description(): string
    {
        return 'Google Analytics and the Meta Pixel on public pages, only for visitors who say yes. Our own numbers work without it.';
    }

    public function settings(): array
    {
        return [new SettingDefinition('measure.advice', 'Who approved the cookie words', 'The lawyer and the date. Without it nobody is asked and nothing loads. The privacy policy must name Google and Meta first.', 'text', null, ['max:160'], isSensitive: true)];
    }

    public function boot(): void
    {
        Inertia::share('measure', fn (): ?array => app(Counting::class)->page(request()));
    }
}
