<?php

declare(strict_types=1);

namespace App\Modules\Leads;

use Illuminate\Support\Facades\DB;
use stdClass;

/** What a person can tick in the enquiry form of a home and of an agent. SRE writes the words, and keeps the order. */
final class AskTypes
{
    public const PLACES = ['home' => 'On a property page', 'agent' => 'On the page of an agent'];

    public const MOST = 12;

    /** @var array<string, string>|null */
    private ?array $labels = null;

    /** @return list<array{key: string, label: string, needsWords: bool}> those that people see, in order */
    public function of(string $place): array
    {
        return array_values(DB::table('ask_types')->where(['place' => $place, 'is_on' => true])->orderBy('position')->orderBy('id')->get()->map(fn (stdClass $one): array => ['key' => (string) $one->key, 'label' => (string) $one->label, 'needsWords' => (bool) $one->needs_words])->all());
    }

    /** Also for one that is off now, because older leads still have it. */
    public function label(string $key): string
    {
        $this->labels ??= DB::table('ask_types')->orderByDesc('place')->pluck('label', 'key')->map(fn (mixed $label): string => (string) $label)->all();

        return $key === 'call' ? 'A call' : ($this->labels[$key] ?? $key);
    }
}
