<?php

declare(strict_types=1);

namespace App\Modules\Messages;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * An email in the words of HQ.
 *
 * @property int $id
 * @property string|null $key
 * @property string $name
 * @property string $subject
 * @property list<array<string, mixed>> $blocks
 * @property array{subject: string, blocks: list<array<string, mixed>>}|null $was
 * @property int|null $user_id
 * @property CarbonImmutable $updated_at
 */
final class Edition extends Model
{
    protected $table = 'letter_editions';

    protected $guarded = [];

    protected $attributes = ['key' => null, 'was' => null, 'user_id' => null];

    /** How a letter asks for these words. */
    public function name(): string
    {
        return $this->key ?? "own.{$this->id}";
    }

    public function plainSubject(User $to): string
    {
        return strtr($this->subject, ['{first}' => $to->firstName(), '{title}' => $this->name, '{subject}' => $this->name, '{company}' => 'Social Real Estate']);
    }

    /** Where the bell leads: the first page of ours that the email leads to. */
    public function page(): string
    {
        foreach ($this->blocks as $one) {
            if ($one['type'] === 'button' && str_starts_with((string) ($one['link'] ?? ''), '/')) {
                return mb_substr((string) $one['link'], 0, 200);
            }
        }

        return '/dashboard';
    }

    protected function casts(): array
    {
        return ['blocks' => 'array', 'was' => 'array', 'updated_at' => 'immutable_datetime'];
    }
}
