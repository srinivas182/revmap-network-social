<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A private record of a home. Nobody but the owner sees it before they choose what to do with it.
        Schema::create('property_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20)->default('residential');
            $table->string('category', 40);
            $table->string('unit', 20)->nullable();
            $table->string('street_number', 30);
            $table->string('street', 120);
            $table->string('suburb', 80);
            $table->string('state', 3);
            $table->string('postcode', 4);
            $table->unsignedSmallInteger('beds')->nullable();
            $table->unsignedSmallInteger('baths')->nullable();
            $table->unsignedSmallInteger('cars')->nullable();
            $table->unsignedBigInteger('land_m2')->nullable();
            // What the owner hopes for, in dollars. Private.
            $table->unsignedBigInteger('hope')->nullable();
            // now, soon, later or unsure
            $table->string('sell_when', 10)->default('unsure');
            // alone or agent, once chosen
            $table->string('way', 10)->nullable();
            $table->foreignId('listing_id')->nullable()->unique()->constrained()->nullOnDelete();
            // The steps of the state that the owner read and ticked, word for word.
            $table->jsonb('steps')->nullable();
            // Costs outside SRE that the owner typed, to see the whole sum.
            $table->jsonb('costs')->default('{}');
            $table->timestampsTz();
            $table->index(['user_id', 'id']);
        });

        Schema::create('card_proofs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('card_id')->constrained('property_cards')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // owner, together, company or attorney
            $table->string('relation', 10);
            $table->jsonb('files');
            $table->text('signed_words');
            $table->string('signed_by', 120);
            // waiting, ok or refused
            $table->string('status', 8)->default('waiting');
            $table->string('reason', 300)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampTz('files_gone_at')->nullable();
            $table->timestampTz('created_at');
            $table->index(['status', 'created_at']);
        });
        DB::statement('alter table card_proofs add constraint card_proofs_two_people check (decided_by is null or decided_by <> user_id)');
        DB::statement("create unique index card_proofs_one_waiting on card_proofs (card_id) where status = 'waiting'");

        // A seller asks an agent, the agent answers, and the seller chooses one.
        Schema::create('seller_asks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('card_id')->constrained('property_cards')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('agency_id')->nullable();
            // asked, answered, no, chosen, closed or ended
            $table->string('status', 10)->default('asked');
            // The name, email and phone the seller agreed to give, and the words beside the box.
            $table->jsonb('contact');
            $table->string('agreed', 300);
            $table->string('message', 1000)->nullable();
            // What the agent charges: a part of the price, or one amount in dollars, and for marketing.
            $table->decimal('percent', 5, 2)->nullable();
            $table->unsignedInteger('fixed')->nullable();
            $table->unsignedInteger('marketing')->nullable();
            $table->string('answer', 1000)->nullable();
            $table->unsignedSmallInteger('days')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('chosen_at')->nullable();
            // Until when the seller stays with this agent, as the agent said before the seller chose.
            $table->date('stays_until')->nullable();
            $table->timestampTz('leave_asked_at')->nullable();
            $table->string('leave_reason', 300)->nullable();
            $table->string('leave_answer', 300)->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->foreignId('listing_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampsTz();
            $table->index(['agent_id', 'status']);
            $table->index(['card_id', 'status']);
        });
        DB::statement("create unique index seller_asks_one_chosen on seller_asks (card_id) where status = 'chosen'");
        DB::statement("create unique index seller_asks_one_open on seller_asks (card_id, agent_id) where status in ('asked', 'answered')");

        // Who may follow a home as its seller.
        Schema::create('home_sellers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('email')->nullable();
            $table->char('token', 40)->nullable()->unique();
            // invited, active or ended
            $table->string('status', 10);
            $table->unsignedBigInteger('invited_by')->nullable();
            $table->boolean('wants_report')->default(true);
            $table->timestampsTz();
            $table->unique(['listing_id', 'user_id']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('seller_homes', function (Blueprint $table): void {
            $table->foreignId('listing_id')->primary()->constrained()->cascadeOnDelete();
            // The agent lets the seller read new chats about the home. Whoever writes is told first.
            $table->boolean('may_read')->default(false);
            $table->string('note', 1000)->nullable();
            $table->unsignedBigInteger('note_by')->nullable();
            $table->timestampTz('note_at')->nullable();
        });

        Schema::create('seller_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('listing_id')->constrained()->cascadeOnDelete();
            // The Monday of the week it is about.
            $table->date('week');
            $table->jsonb('numbers');
            $table->jsonb('advice');
            $table->string('note', 1000)->nullable();
            $table->unsignedSmallInteger('sent')->default(0);
            $table->timestampTz('created_at');
            $table->unique(['listing_id', 'week']);
        });

        // What an owner without an agent must do in each state. Closed until a lawyer has read it.
        Schema::create('seller_states', function (Blueprint $table): void {
            $table->string('state', 3)->primary();
            $table->boolean('is_open')->default(false);
            $table->jsonb('before');
            $table->jsonb('later');
            $table->string('link', 250)->nullable();
            $table->string('lawyer', 120)->nullable();
            $table->date('lawyer_on')->nullable();
            $table->unsignedSmallInteger('version')->default(1);
            $table->timestampTz('updated_at')->nullable();
        });

        $states = [
            'VIC' => [['I have a due diligence checklist ready, and I give it to everyone who looks at my home.'], ['The buyer gets the section 32 statement before they sign.', 'A conveyancer or lawyer makes the contract.'], null],
            'NSW' => [['A lawyer or conveyancer has made the contract of sale, with the documents that the law asks for. I may not advertise before it is ready.'], ['A pool certificate is with the contract when there is a pool.'], 'https://www.nsw.gov.au/housing-and-construction/buying-and-selling-property/selling-a-property/using-an-agent-or-selling-privately'],
            'QLD' => [['I know that the buyer must get a seller disclosure statement (Form 2) and its certificates before they sign.'], ['Smoke alarms meet the rules for a sale.', 'A pool safety certificate is ready when there is a pool, or the buyer gets the notice that there is none.'], null],
            'SA' => [['I know that the buyer must get a vendor\'s statement (Form 1), at least 10 clear days before settlement.'], ['The buyer\'s information notice (Form R3) is ready.', 'Offers are in writing.', 'Only a registered auctioneer may hold an auction.'], 'https://www.sa.gov.au/topics/planning-and-property/buying-and-selling/selling-a-property-yourself'],
            'WA' => [['I know which papers my home needs. A strata home needs a disclosure statement before the buyer signs.'], ['Smoke alarms and safety switches meet the rules before the title moves.', 'The pool barrier meets the rules.'], null],
            'TAS' => [['I have asked a conveyancer or lawyer what I must tell buyers.'], ['A conveyancer or lawyer makes the contract.'], null],
            'ACT' => [['The contract and its papers are ready, with a building report, and a pest report for a home that was lived in. I may not advertise before.', 'My advert shows the energy rating.'], ['The reports are not older than 3 months on the day I first advertise.'], null],
            'NT' => [['I have asked a conveyancer or lawyer what I must tell buyers.'], ['Old smoke alarms are changed before settlement.', 'The pool papers are ready.'], null],
        ];

        foreach ($states as $state => [$before, $later, $link]) {
            DB::table('seller_states')->insert(['state' => $state, 'before' => json_encode($before), 'later' => json_encode($later), 'link' => $link, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (['seller_states', 'seller_reports', 'seller_homes', 'home_sellers', 'seller_asks', 'card_proofs', 'property_cards'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
