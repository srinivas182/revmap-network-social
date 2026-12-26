<?php

declare(strict_types=1);

namespace App\Modules\Clients;

use App\Models\User;
use App\Modules\Search\Contracts\HomeMatcher;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Three clients of the buyers agent: one with homes and answers, one who just started, one who has not joined. */
final class ClientsSamples implements ProvidesSamples
{
    public function __construct(private readonly HomeMatcher $match) {}

    /** After the homes are in the search. */
    public function order(): int
    {
        return 95;
    }

    public function samples(Cast $cast): void
    {
        $first = $this->brief($cast, $cast->person('buyer'), 'Mia Chen', ['places' => ['geelong-vic-3220'], 'max' => 1_400_000, 'beds' => 2], 'A quiet street, close to a train, and room for a dog.', 12);
        $second = $this->brief($cast, $cast->person('buyer2'), 'Tom Reed', ['max' => 900_000], 'Close to shops. No stairs.', 30);
        $this->brief($cast, null, 'Ann Archer', ['places' => ['lara-vic-3212'], 'max' => 950_000, 'beds' => 3], null, 1);
        $says = [['yes', 'Can we see it on Saturday?', 'The garden is private, and the train is 6 minutes on foot.'], ['maybe', 'The kitchen is small.', 'New roof in 2024.'], ['no', 'Too close to the road.', null], [null, null, 'Just listed. I know the agent, so we can go in early.']];

        foreach (array_slice(array_column($this->match->find($first->wish)['homes'], 'id'), 0, 4) as $at => $id) {
            [$answer, $reply, $note] = $says[$at];
            $first->picks()->create(['listing_id' => $id, 'note' => $note, 'answer' => $answer, 'reply' => $reply, 'answered_at' => $answer === null ? null : now()->subHours(30 - $at * 5), 'seen_at' => $answer === null ? null : now()->subDays(2), 'created_at' => now()->subDays(4 - $at)]);
        }

        foreach (array_slice(array_column($this->match->find($second->wish)['homes'], 'id'), 0, 2) as $id) {
            $second->picks()->create(['listing_id' => $id, 'created_at' => now()->subDay()]);
        }
    }

    /** @param array<string, mixed> $wish */
    private function brief(Cast $cast, ?User $user, string $name, array $wish, ?string $words, int $days): Brief
    {
        $mark = hash('sha256', $name);
        $path = 'authorities/'.Str::random(40);
        $user === null || Storage::disk('local')->put($path, encrypt('%PDF-1.4 sample', false));

        return Brief::query()->create([
            'agent_id' => $cast->person('buyersagent')->id, 'user_id' => $user?->id, 'name' => $name, 'email' => $user === null ? 'ann.archer'.Cast::DOMAIN : $user->email, 'phone' => '0400 555 700', 'status' => $user === null ? 'new' : 'open',
            'wish' => $this->match->clean(['market' => 'buy', ...$wish]), 'words' => $words, 'token' => Str::random(40), 'joined_at' => $user === null ? null : now()->subDays($days), 'looked_at' => now()->subDays(40), 'created_at' => now()->subDays($days + 1),
            ...$user === null ? [] : ['paper' => ['path' => $path, 'name' => 'Sample agreement.pdf', 'mime' => 'application/pdf', 'size' => 32_100], 'paper_mark' => $mark, 'paper_until' => today()->addMonths(3), 'agreed' => ['name' => $name, 'at' => now()->subDays($days)->toIso8601String(), 'mark' => $mark]],
        ]);
    }
}
