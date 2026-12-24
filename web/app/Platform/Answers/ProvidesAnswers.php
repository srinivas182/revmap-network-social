<?php

declare(strict_types=1);

namespace App\Platform\Answers;

/** A module that can answer questions. Admin decides who may ask it. */
interface ProvidesAnswers
{
    /** homes, home, prices, help or work */
    public function about(): string;

    public function look(string $question, Asker $asker): ?Found;
}
