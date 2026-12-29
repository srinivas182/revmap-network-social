<?php

declare(strict_types=1);

namespace App\Modules\Papers;

use App\Platform\Features\Features;
use App\Platform\Modules\Module;
use Inertia\Inertia;

final class PapersModule extends Module
{
    public function key(): string
    {
        return 'papers';
    }

    public function name(): string
    {
        return 'Documents of a home';
    }

    public function description(): string
    {
        return 'The agent adds the contract, reports and other documents. Each one is private, for everyone, or sent to the Saved section of people who ask.';
    }

    public function listeners(): array
    {
        return ['folder.dropped' => [OnFolderDropped::class], 'account.erased' => [OnAccountErased::class]];
    }

    public function boot(): void
    {
        Inertia::share('papers', fn (): bool => app(Features::class)->enabled('module.papers', auth()->user()));
    }

    public function samples(): string
    {
        return PapersSamples::class;
    }
}
