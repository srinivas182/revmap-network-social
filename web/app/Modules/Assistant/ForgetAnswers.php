<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Platform\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ForgetAnswers extends Command
{
    protected $signature = 'assistant:forget';

    protected $description = 'Removes old questions and answers of the assistant, and the details of people who booked a call.';

    public function handle(Settings $settings): void
    {
        DB::table('ai_answers')->where('created_at', '<', now()->subDays((int) $settings->get('assistant.keep-days')))->delete();
        Call::query()->whereNull('cleared_at')->where('starts_at', '<', now()->subMonths((int) $settings->get('assistant.keep-calls')))->update(Call::CLEARED + ['cleared_at' => now()]);
    }
}
