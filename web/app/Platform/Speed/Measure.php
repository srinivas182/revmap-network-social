<?php

declare(strict_types=1);

namespace App\Platform\Speed;

/** One thing that was timed, and how fast it must be. */
final readonly class Measure
{
    /**
     * @param  float  $first  the first time, when nothing is in memory yet
     * @param  float  $usual  the middle one of many
     */
    public function __construct(public string $name, public float $first, public float $usual, public float $target, public string $unit = 'ms', public string $note = '') {}

    public function isGood(): bool
    {
        return $this->usual <= $this->target;
    }

    /** @return array{name: string, first: float, usual: float, target: float, unit: string, note: string, ok: bool} */
    public function toArray(): array
    {
        return ['name' => $this->name, 'first' => $this->first, 'usual' => $this->usual, 'target' => $this->target, 'unit' => $this->unit, 'note' => $this->note, 'ok' => $this->isGood()];
    }

    /** @param  callable(): mixed  $work */
    public static function time(string $name, float $target, callable $work, int $times = 7, string $note = ''): self
    {
        $all = [];

        for ($at = 0; $at < $times; $at++) {
            $start = hrtime(true);
            $work();
            $all[] = (hrtime(true) - $start) / 1e6;
        }

        $first = $all[0];
        sort($all);

        return new self($name, round($first, 1), round($all[intdiv($times, 2)], 1), $target, note: $note);
    }
}
