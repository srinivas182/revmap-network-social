<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Models\User;
use App\Platform\Answers\Asker;
use App\Platform\Answers\Found;
use App\Platform\Roles\Role;
use App\Platform\Skills\Done;
use App\Platform\Skills\NotClear;
use App\Platform\Skills\Plan;
use App\Platform\Skills\ProvidesSkills;
use App\Platform\Skills\Skill;
use App\Platform\Skills\Wish;
use Illuminate\Database\Eloquent\Collection;

/** "What is the number of Sam?", "Add Sam Lee 0400 111 222 to my contacts" and "Add a note to Sam". */
final readonly class ContactSkills implements ProvidesSkills
{
    public function __construct(private Book $book) {}

    public function skills(Asker $asker): array
    {
        return $asker->user === null || $asker->role === null || $asker->role->role === Role::Admin ? [] : [
            new Skill('contacts.look', 'Find someone in their address book. "What is the phone number of Sam?"', ['name' => 'the name, company, email or number'], false),
            new Skill('contacts.add', 'Put someone into their address book. "Add Sam Lee, plumber, to my contacts"', ['name' => 'the full name', 'phone' => 'the phone number, if they said it', 'email' => 'the email, if they said it', 'kind' => 'one of: '.implode(', ', array_keys(Contact::KINDS))]),
            new Skill('contacts.note', 'Write a note on someone in their address book who is not a lead', ['name' => 'the name', 'words' => 'the note, in their own words']),
        ];
    }

    public function hear(string $words, Asker $asker): ?Wish
    {
        if ($this->skills($asker) === []) {
            return null;
        }

        $text = trim((string) preg_replace('/^(?:(?:please|can you|could you|hey|ok)[ ,]+)+/i', '', trim($words)), " \t?!.");

        if (preg_match('/^(?:add|save|put|new)(?: an?)? ?(?:contact)?[\s:,-]*(.*?)(?:,? ?(?:to|in|into)(?: my| the| our)? (?:contacts|address book|phone book|book))?$/iu', $text, $part) === 1 && preg_match('/\b(contacts?|address book|phone book)\b/i', $text) === 1 && preg_match('/\b(note|task|workflow|import|file)\b/i', $text) !== 1) {
            preg_match('/[^\s,;<>]+@[^\s,;<>]+/', $part[1], $mail);
            preg_match('/\+?\d[\d ()-]{6,18}\d/', $part[1], $phone);

            return new Wish('contacts.add', ['name' => trim((string) preg_replace('/\b(phone|mobile|number|email|mail)\b\s*:?/i', '', str_replace([$mail[0] ?? "\0", $phone[0] ?? "\0"], '', $part[1])), ' ,;:-'), 'phone' => $phone[0] ?? '', 'email' => $mail[0] ?? '']);
        }

        return match (true) {
            preg_match('/^(?:(?:add|write|put|save|leave|make)(?: an?| the)? )?note (?:to|on|for|about)(?: the)?(?: contact)? (.{2,60}?)(?:\s*[:,-]\s*| that | saying )(.{2,})$/iu', $text, $part) === 1 => new Wish('contacts.note', ['name' => $part[1], 'words' => $part[2]]),
            preg_match('/\b(?:number|phone|mobile|email|address|details) (?:of|for) (.{2,60})$/iu', $text, $part) === 1, preg_match("/^(?:what is|what's|whats|find|show)(?: me)? (.{2,40}?)(?:'s|s'|’s)? (?:number|phone(?: number)?|mobile|email|contact|details)$/iu", $text, $part) === 1, preg_match('/^(?:find|look up|search(?: for)?|who is|call|ring|phone)(?: contact)? (\p{Lu}[\p{L}\'’-]+(?: \p{Lu}[\p{L}\'’-]+){0,2})$/u', $text, $part) === 1 => new Wish('contacts.look', ['name' => $part[1]]),
            preg_match('/^(?:how many|show|open|list)(?: me)?(?: my| our)? contacts(?: do i have)?$/i', $text) === 1 => new Wish('contacts.look'),
            default => null,
        };
    }

    public function look(string $skill, array $said, Asker $asker): Found
    {
        $user = $this->user($asker);
        $name = trim($said['name'] ?? '');
        $steps = [['kind' => 'link', 'label' => 'Open contacts', 'href' => '/contacts']];

        if ($name === '') {
            $total = $this->book->of($user, $asker->role)->count();

            return new Found($total === 0 ? 'Your address book is empty.' : 'You have '.($total === 1 ? '1 person' : number_format($total).' people').' in your address book.', 90, steps: $steps);
        }

        $some = $this->find($asker, $name);

        return new Found(count($some) === 1 ? "Here is {$some->first()?->name}." : 'I found '.count($some).' people.', 90, items: array_values($some->map(fn (Contact $one): array => ['title' => $one->name, 'detail' => implode('. ', array_filter([$one->phone, $one->email, $one->company])), 'action' => 'Open', 'href' => "/contacts?open={$one->id}"])->all()), steps: $steps);
    }

    public function plan(string $skill, array $said, Asker $asker): array
    {
        $user = $this->user($asker);
        $name = mb_substr(trim($said['name'] ?? ''), 0, 120);

        if ($skill === 'contacts.note') {
            $words = trim($said['words'] ?? '');

            return array_values($this->find($asker, $name)->map(fn (Contact $one): Plan => mb_strlen($words) < 2 ? throw new NotClear("What shall I write on {$one->name}?", 'words') : new Plan('Write a note', ['Contact' => $one->name, 'Note' => mb_substr($words, 0, 2000)], ['id' => $one->id, 'words' => mb_substr($words, 0, 2000)], 'Save the note'))->all());
        }

        mb_strlen($name) >= 2 || throw new NotClear('Who is it? Say the name, with a phone number or an email.', 'name');
        $email = Contact::mail($said['email'] ?? null);
        $phone = Contact::key($said['phone'] ?? null) === null ? null : mb_substr(trim($said['phone']), 0, 40);
        $email !== null || $phone !== null || throw new NotClear("What is the phone number of {$name}?", 'phone');
        $same = $this->book->same($user, $asker->role, $email, $phone);
        $same === null || throw new NotClear("{$same->name} is in your address book with this already.");
        $kind = isset(Contact::KINDS[$said['kind'] ?? '']) ? $said['kind'] : 'other';

        return [new Plan('New contact', array_filter(['Name' => $name, 'Phone' => $phone, 'Email' => $email, 'Kind' => $kind === 'other' ? null : Contact::KINDS[$kind]], fn (?string $one): bool => $one !== null), ['name' => $name, 'phone' => $phone, 'email' => $email, 'kind' => $kind], 'Add to my contacts')];
    }

    public function do(string $skill, array $exact, Asker $asker): Done
    {
        $user = $this->user($asker);

        if ($skill === 'contacts.note') {
            $one = $this->book->of($user, $asker->role)->find((int) $exact['id']) ?? throw new NotClear('This person is gone from your address book.');
            $one->note((string) $exact['words'], $user->id);

            return new Done("Your note is on {$one->name}.", 'Open', "/contacts?open={$one->id}");
        }

        $this->book->same($user, $asker->role, $exact['email'], $exact['phone']) === null || throw new NotClear('They are in your address book already.');
        $this->book->of($user, $asker->role)->count() < Book::MOST || throw new NotClear('Your address book is full.');
        $one = Contact::query()->create([...$exact, 'phone_key' => Contact::key($exact['phone']), 'user_id' => $user->id]);

        return new Done("{$one->name} is in your address book.", 'Open', "/contacts?open={$one->id}");
    }

    /** @return Collection<int, Contact> */
    private function find(Asker $asker, string $name): Collection
    {
        mb_strlen($name) >= 2 || throw new NotClear('Who? Say the name.', 'name');
        $some = $this->book->search($this->user($asker), $asker->role, $name)->orderByDesc('is_star')->orderByRaw('lower(name)')->limit(5)->get();

        return $some->isEmpty() ? throw new NotClear("I found nobody called {$name} in your address book.") : $some;
    }

    private function user(Asker $asker): User
    {
        return $asker->user ?? throw new NotClear('Please sign in first.');
    }
}
