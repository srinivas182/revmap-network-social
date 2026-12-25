<?php

declare(strict_types=1);

namespace App\Modules\Access;

use App\Models\User;
use App\Platform\Audit\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class AddStaff extends Command
{
    protected $signature = 'platform:staff {email} {--name=SRE staff}';

    protected $description = 'Create a staff account, or give an account staff access';

    public function handle(Audit $audit): int
    {
        $email = Str::lower((string) $this->argument('email'));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            // Asked for, never passed on the command line, so it stays out of history.
            $password = (string) $this->secret('Choose a password (12 characters or more)');

            $check = Validator::make(
                ['email' => $email, 'password' => $password],
                ['email' => ['required', 'email'], 'password' => ['required', Password::min(12), new NotLeaked]],
            );

            if ($check->fails()) {
                $this->error($check->errors()->first());

                return self::FAILURE;
            }

            $user = new User(['name' => (string) $this->option('name'), 'email' => $email, 'password' => $password]);
        }

        $user->is_staff = true;
        $user->save();
        $audit->record('staff.added', 'user:'.$user->id);

        $this->info("{$email} can now sign in at ".route('login'));

        return self::SUCCESS;
    }
}
