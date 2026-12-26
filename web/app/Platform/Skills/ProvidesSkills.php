<?php

declare(strict_types=1);

namespace App\Platform\Skills;

use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;

/**
 * What one module lets the assistant look up and do in the back office.
 * Each method checks again what this person may see and change: the assistant can never do more than they can by hand.
 */
interface ProvidesSkills
{
    /** @return list<Skill> only what this person may use, in the role they use now */
    public function skills(Asker $asker): array;

    /** Understands common words without AI, so it is free and at once. Null when the words are for somebody else. */
    public function hear(string $words, Asker $asker): ?Wish;

    /**
     * @param  array<string, string>  $said
     *
     * @throws NotClear
     */
    public function look(string $skill, array $said, Asker $asker): Found;

    /**
     * @param  array<string, string>  $said
     * @return list<Plan> more than one when the words fit more than one thing; the person chooses
     *
     * @throws NotClear
     */
    public function plan(string $skill, array $said, Asker $asker): array;

    /**
     * @param  array<string, mixed>  $exact  from a plan that this person saw
     *
     * @throws NotClear
     */
    public function do(string $skill, array $exact, Asker $asker): Done;
}
