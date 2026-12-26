<?php

declare(strict_types=1);

namespace App\Modules\Contacts;

use App\Models\User;
use App\Platform\Samples\AddsSamples;
use App\Platform\Samples\Cast;
use App\Platform\Samples\ProvidesSamples;
use Illuminate\Support\Facades\DB;

/** A book with made-up people for the agent and the socialiser. Their addresses lead nowhere. */
final class ContactsSamples implements AddsSamples, ProvidesSamples
{
    private const PEOPLE = [
        'agent' => [['Ava Thompson', 'buyer', null, 'Looks for three bedrooms near the station.'], ['Ben Carter', 'buyer', null, 'Has a loan until March.'], ['Clara Jones', 'seller', null, 'Thinks about selling in autumn.'], ['Dev Patel', 'trade', 'Patel Plumbing', 'Comes on the same day.'], ['Ella Nguyen', 'landlord', null, null], ['Finn Walsh', 'trade', 'Walsh Photos', 'Two days before is enough.'], ['Grace Kim', 'buyer', null, null], ['Harry Lowe', 'agent', 'Sample River Homes', null], ['Isla Brown', 'seller', null, 'Asked for a price guide.'], ['Jonas Weber', 'renter', null, null], ['Kira Singh', 'community', 'Sample Primary School', 'Runs the fair in October.'], ['Leo Martin', 'buyer', null, null], ['Maya Wright', 'landlord', null, 'Two units in Lara.'], ['Nico Russo', 'trade', 'Russo Gardens', null]],
        'socialiser' => [['Amy Fox', 'friend', null, 'Moves to Torquay next year.'], ['Bruno Costa', 'friend', null, null], ['Carla Reid', 'community', 'Sample Surf Club', null], ['Dan Hill', 'friend', null, 'His sister sells her home.'], ['Eve Stone', 'other', null, null]],
    ];

    public function order(): int
    {
        return 98;
    }

    public function samples(Cast $cast): void
    {
        $this->add();
    }

    public function add(): void
    {
        foreach (self::PEOPLE as $key => $people) {
            $user = User::query()->where('email', $key.Cast::DOMAIN)->first();

            if ($user === null || Contact::query()->where('user_id', $user->id)->exists()) {
                continue;
            }

            foreach ($people as $at => [$name, $kind, $company, $note]) {
                // Numbers that the regulator keeps free for films and books.
                $phone = sprintf('0491 570 %03d', ($key === 'agent' ? 100 : 300) + $at);
                $one = Contact::query()->create(['user_id' => $user->id, 'name' => $name, 'kind' => $kind, 'company' => $company, 'phone' => $phone, 'phone_key' => Contact::key($phone), 'email' => $at % 3 === 2 ? null : strtolower(str_replace(' ', '.', $name)).'@example.test', 'is_star' => $at % 5 === 0, 'source' => $at % 2 === 0 ? 'file' : 'hand', 'created_at' => now()->subDays($at * 4)]);
                $note === null || DB::table('contact_notes')->insert(['contact_id' => $one->id, 'user_id' => $user->id, 'words' => $note, 'created_at' => now()->subDays($at)]);
            }
        }
    }
}
