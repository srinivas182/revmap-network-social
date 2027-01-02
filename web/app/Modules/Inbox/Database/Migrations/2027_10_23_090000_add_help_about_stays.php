<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const ARTICLES = [
        ['buy', 'How do I book a stay?', "1. Open [Stays](/stays) and type a town.\n2. Choose the day you arrive and the day you leave. You see the whole price.\n3. Press **Book**, and choose how to pay.\n\nWith a card you are booked at once. When you pay at the property, the owner says yes first. Your booking is with the owner, and your money goes to the owner."],
        ['buy', 'Who answers a question about a stay?', "Its owner. Open the page of the home and press **Ask the owner**. You need no account, and the answer comes by email.\n\nSocial Real Estate only advertises the home. We do not own, manage, insure or guard it, and we cannot answer for it. In danger, call 000."],
        ['other', 'How do I advertise my holiday home?', "1. Join as an owner of a stay, or add that role under **Login As**.\n2. Press **Add a stay**. Add the facts, five photos or more, and your prices.\n3. Write how far it is to the beach, the shops and so on. Guests ask this most.\n4. Send it. We look at a paper that shows your right to let the home, and then it goes on the site.\n\nYou pay a fixed price a week, as the [price page](/prices) says, and no commission."],
    ];

    public function up(): void
    {
        foreach (self::ARTICLES as [$topic, $title, $body]) {
            DB::table('help_articles')->insertOrIgnore(['slug' => Str::slug($title), 'topic' => $topic, 'title' => $title, 'body' => $body, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        DB::table('help_articles')->whereIn('slug', array_map(fn (array $one): string => Str::slug($one[1]), self::ARTICLES))->whereNull('user_id')->delete();
    }
};
