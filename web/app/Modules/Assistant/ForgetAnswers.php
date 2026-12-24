<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Platform\Settings\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ForgetAnswers extends Command
{
    protected $signature = 'assistant:forget';

    protected $description = 'Removes old questions and answers of the assistant.';

    public function handle(Settings $settings): void
    {
        DB::table('ai_answers')->where('created_at', '<', now()->subDays((int) $settings->get('assistant.keep-days')))->delete();
    }
}
