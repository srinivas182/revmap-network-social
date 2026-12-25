<?php

declare(strict_types=1);

namespace App\Modules\Health;

use App\Modules\Health\Checks\BackupCheck;
use App\Modules\Health\Checks\CacheCheck;
use App\Modules\Health\Checks\DatabaseCheck;
use App\Modules\Health\Checks\DiskSpaceCheck;
use App\Modules\Health\Checks\FilesCheck;
use App\Modules\Health\Checks\PagesCheck;
use App\Modules\Health\Checks\QueueCheck;
use App\Modules\Health\Checks\SchedulerCheck;
use App\Modules\Health\Checks\WorkerCheck;
use App\Platform\Settings\Settings;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Mail;
use Throwable;

final class HealthMonitor
{
    private const CHECKS = [
        DatabaseCheck::class, CacheCheck::class, WorkerCheck::class, QueueCheck::class, SchedulerCheck::class,
        FilesCheck::class, PagesCheck::class, BackupCheck::class, DiskSpaceCheck::class,
    ];

    public function __construct(
        private readonly Container $container,
        private readonly Settings $settings,
    ) {}

    /** @return list<array{name: string, status: string, message: string}> */
    public function run(): array
    {
        return array_map(function (string $class): array {
            $check = $this->container->make($class);

            try {
                $result = $check->run();
            } catch (Throwable $error) {
                report($error);
                $result = new CheckResult(Status::Down, 'Not answering');
            }

            return ['name' => $check->name(), 'status' => $result->status->value, 'message' => $result->message];
        }, self::CHECKS);
    }

    /** Checks everything, saves it, and warns the team when the state changes. */
    public function sample(): HealthSample
    {
        $checks = $this->run();
        $status = Status::worst(array_map(fn (array $check): Status => Status::from($check['status']), $checks));

        $earlier = HealthSample::query()->latest('id')->limit(2)->get();
        $sample = HealthSample::query()->create(['status' => $status, 'checks' => $checks]);

        // Two "down" results in a row, so one slow moment does not wake anyone.
        $wasDown = fn (int $index): bool => $earlier->get($index)?->status === Status::Down;

        if ($status === Status::Down && $wasDown(0) && ! $wasDown(1)) {
            $this->warn($sample, recovered: false);
        } elseif ($status !== Status::Down && $wasDown(0) && $wasDown(1)) {
            $this->warn($sample, recovered: true);
        }

        return $sample;
    }

    private function warn(HealthSample $sample, bool $recovered): void
    {
        $email = $this->settings->get('health.alert-email');

        if (is_string($email) && $email !== '') {
            // Sent now, not queued: the queue may be the part that is down.
            rescue(fn () => Mail::to($email)->send(new HealthAlert($sample, $recovered)));
        }
    }
}
