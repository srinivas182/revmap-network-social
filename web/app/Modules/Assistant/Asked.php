<?php

declare(strict_types=1);

namespace App\Modules\Assistant;

use App\Platform\Answers\Asker;

/** One question, from whom and where. */
final readonly class Asked
{
    /** @param string|null $wish one of Wish::ABOUT */
    public function __construct(public string $question, public Asker $asker, public Where $where, public ?string $chat, public ?string $wish) {}
}
