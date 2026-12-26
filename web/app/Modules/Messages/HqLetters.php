<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\Messages\Contracts\OwnLetters;
use App\Platform\Features\Features;

final readonly class HqLetters implements OwnLetters
{
    public function __construct(private Notifier $notifier, private Features $features) {}

    public function names(): array
    {
        return Edition::query()->whereNull('key')->orderBy('name')->get()->mapWithKeys(fn (Edition $one): array => [$one->name() => $one->name])->all();
    }

    public function send(string $key, User $to, string $once): bool
    {
        $edition = Edition::query()->whereNull('key')->find((int) substr($key, 4));

        if ($edition === null || $to->is_group || ! $this->features->enabled('messages.news', $to)) {
            return false;
        }

        $this->notifier->tell($to, new Alert(AlertKind::News, "news.{$once}", $edition->plainSubject($to), 'News from Social Real Estate', $edition->page(), SendNews::letter($edition, $to)));

        return true;
    }
}
