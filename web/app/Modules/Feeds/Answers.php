<?php

declare(strict_types=1);

namespace App\Modules\Feeds;

use App\Models\User;
use App\Modules\Listings\Contracts\Kind;
use App\Modules\Listings\Contracts\ListingIntake;
use App\Modules\People\Contracts\AgencyDirectory;
use App\Platform\Audit\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Turns what we cannot place into simple questions, and uses every answer from then on. */
final class Answers
{
    public const NOBODY = 'nobody';

    public function __construct(private readonly AgencyDirectory $directory, private readonly ListingIntake $intake, private readonly Audit $audit) {}

    /** @return array{fields: array<string, mixed>, notes: list<string>, hash: string, hold: bool, questions: list<int>} */
    public function use(Connection $connection, Item $item): array
    {
        $fields = $item->payload['fields'];
        $asked = $item->payload['questions'] ?? [];
        $agent = $fields['crm_agent'] ?? null;

        // Soldly writes one address for each home, so the name is what tells us who it is.
        if (is_array($agent) && Str::startsWith(Str::lower($agent['email'] ?? ''), 'listing-')) {
            unset($agent['email']);
        }

        if ($connection->user_id !== null) {
            // An agent's own CRM: homes without a name we know are that agent's.
            $fields['agent_id'] = $connection->user_id;
        } elseif (is_array($agent) && ! (isset($agent['email']) && $this->directory->agentByEmail($connection->agency_id, $agent['email']) !== null)) {
            $asked[] = ['kind' => 'agent', 'key' => Str::lower($agent['email'] ?? $agent['name'] ?? ''), 'asked' => trim(($agent['name'] ?? '').(isset($agent['email']) ? " ({$agent['email']})" : ''))];
        }

        $used = $notes = $ids = [];
        $hold = false;

        foreach ($asked as $one) {
            $question = Question::query()->createOrFirst(['connection_id' => $connection->id, 'kind' => $one['kind'], 'key' => mb_substr($one['key'], 0, 160)], ['asked' => mb_substr($one['asked'], 0, 160)]);
            $question->wasRecentlyCreated && $this->start($question, $connection, is_array($agent) ? $agent : []);
            $ids[] = $question->id;
            $answer = $this->fields($question, $connection->agency_id);

            if ($answer !== []) {
                $used[$one['kind']] = $question->answer;
                $fields = [...$fields, ...$answer];
            } elseif ($question->answer === null) {
                $note = Question::note($question->kind, $question->asked);
                $note === null || $notes[] = $note;
                $hold = $hold || $question->kind === 'status';
            }
        }

        return ['fields' => $fields, 'notes' => $notes, 'hold' => $hold, 'questions' => $ids, 'hash' => $used === [] ? $item->payload['hash'] : hash('sha256', $item->payload['hash'].json_encode($used))];
    }

    /**
     * Remembers which homes each question is about, so an answer can reach them.
     *
     * @param  list<int>  $questions
     */
    public function link(Connection $connection, Item $item, array $questions): void
    {
        // A short update says nothing about the type or the agent, so those stay as they were.
        $said = isset($item->payload['fields']['kind']) ? ['type', 'status', 'agent'] : ['status'];

        DB::table('feed_question_listings')->where('external_id', $item->external_id)->whereNotIn('question_id', $questions)
            ->whereIn('question_id', Question::query()->select('id')->where('connection_id', $connection->id)->whereIn('kind', $said))->delete();
        DB::table('feed_question_listings')->insertOrIgnore(array_map(fn (int $id): array => ['question_id' => $id, 'external_id' => $item->external_id], $questions));
    }

    public function answer(Question $question, Connection $connection, string $answer, User $by): int
    {
        return DB::transaction(function () use ($question, $connection, $answer, $by): int {
            $before = $question->answer;
            $question->update(['answer' => $answer, 'answered_by' => $by->id, 'answered_at' => now()]);
            $this->audit->record('feed.answered', "agency:{$connection->agency_id}", ['answer' => $before], ['question' => $question->words(), 'answer' => $answer]);
            $homes = array_values(DB::table('feed_question_listings')->where('question_id', $question->id)->pluck('external_id')->all());

            return $this->intake->correct($connection->agency_id, $homes, $this->fields($question, $connection->agency_id), Question::note($question->kind, $question->asked), $by, $connection->source());
        });
    }

    /**
     * Nobody is asked what we know already: an answer from another CRM of this agency counts here too,
     * and an agent whom we do not know is simply not on Social Real Estate yet.
     *
     * @param  array{name?: string, email?: string, phone?: string}  $agent
     */
    private function start(Question $question, Connection $connection, array $agent): void
    {
        $known = Question::query()->where(['kind' => $question->kind, 'key' => $question->key])->whereKeyNot($question->id)->whereNotNull('answer')
            ->whereIn('connection_id', Connection::query()->select('id')->where('agency_id', $connection->agency_id))->latest('answered_at')->first();

        if ($known !== null) {
            $question->update($known->only(['answer', 'answered_by', 'answered_at']));

            return;
        }

        if ($question->kind === 'agent') {
            $same = array_keys(array_filter($this->directory->team($connection->agency_id), fn (string $name): bool => Str::lower($name) === Str::lower(trim($agent['name'] ?? ''))));
            $question->update(['answer' => count($same) === 1 ? (string) $same[0] : self::NOBODY, 'answered_at' => now()]);
        }
    }

    /** Someone whom a CRM named before has joined the agency. Their homes become theirs. */
    public function joined(User $user, int $agencyId): void
    {
        $waiting = Question::query()->where(['kind' => 'agent', 'answer' => self::NOBODY])->whereNull('answered_by')->whereIn('key', [Str::lower($user->email), Str::lower($user->name)])
            ->whereIn('connection_id', Connection::query()->select('id')->where('agency_id', $agencyId))->get();

        foreach ($waiting as $question) {
            $this->answer($question, Connection::query()->findOrFail($question->connection_id), (string) $user->id, $user);
        }
    }

    /** @return array<int|string, string> value => label */
    public function choices(Question $question, int $agencyId): array
    {
        return match ($question->kind) {
            'type' => collect((Kind::tryFrom(Str::before($question->key, ':')) ?? Kind::Residential)->categories())->mapWithKeys(fn (string $one): array => [$one => $one])->all(),
            'status' => Question::STATUSES,
            default => $this->directory->team($agencyId) + [self::NOBODY => 'Not on Social Real Estate yet'],
        };
    }

    /** @return array<string, mixed> */
    private function fields(Question $question, int $agencyId): array
    {
        return match (true) {
            $question->answer === null, $question->answer === self::NOBODY => [],
            $question->kind === 'type' => ['category' => $question->answer],
            $question->kind === 'status' => ['status' => $question->answer],
            // Someone who has left the agency is not given homes any more.
            isset($this->directory->team($agencyId)[(int) $question->answer]) => ['agent_id' => (int) $question->answer],
            default => [],
        };
    }
}
