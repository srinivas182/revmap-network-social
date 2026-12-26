<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use App\Modules\Messages\Contracts\Alert;
use App\Modules\Messages\Contracts\AlertKind;
use App\Modules\Messages\Contracts\Letter;
use App\Modules\Messages\Contracts\Notifier;
use App\Modules\People\Contracts\Memberships;
use App\Platform\Roles\Role;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\URL;

/** An email of HQ, to everyone with one role. The bell shows it to all; the email itself goes to those who said yes to news. */
final class SendNews implements ShouldQueue
{
    use Queueable;

    public const SLICE = 200;

    public int $tries = 3;

    public function __construct(private readonly int $edition, private readonly int $send, private readonly ?string $role, private readonly int $after = 0) {}

    public function handle(Notifier $notifier, Memberships $members): void
    {
        $edition = Edition::query()->find($this->edition);

        if ($edition === null) {
            return;
        }

        $people = $members->with($this->role === null ? null : Role::from($this->role))->where('id', '>', $this->after)->orderBy('id')->limit(self::SLICE)->get();

        foreach ($people as $one) {
            // The key makes sure that a second try never tells anyone twice.
            $notifier->tell($one, new Alert(AlertKind::News, "news.{$this->send}", $edition->plainSubject($one), 'News from Social Real Estate', $edition->page(), self::letter($edition, $one)));
        }

        if ($people->count() === self::SLICE) {
            self::dispatch($this->edition, $this->send, $this->role, (int) $people->max('id'));
        }
    }

    public static function letter(Edition $edition, User $to): Letter
    {
        return new Letter($edition->subject, $edition->name, $to->firstName(), [], stop: URL::signedRoute('news.stop', ['id' => $to->id]), key: $edition->name());
    }
}
