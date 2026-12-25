<?php

declare(strict_types=1);

namespace App\Modules\Scale;

use App\Modules\Search\Contracts\Marks;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Fills a new, empty database with invented homes, so speed is measured and not guessed.
 * It only works on a database whose name ends in "_load". The real one can never be touched.
 */
final class MakeLoad extends Command
{
    private const STEP = 250_000;

    protected $signature = 'platform:load-make {--homes=100000 : How many listing records} {--agencies=10000 : As many as Australia has}';

    protected $description = 'Fill a load test database with invented homes';

    public function handle(): int
    {
        $name = DB::connection()->getDatabaseName();

        if (! str_ends_with($name, '_load')) {
            $this->error("This works only on a database whose name ends in _load. Now it is {$name}.");

            return self::FAILURE;
        }

        if (DB::table('listings')->exists() || DB::table('users')->exists()) {
            $this->error('This database is not empty. Make a new one first.');

            return self::FAILURE;
        }

        $homes = max(1000, (int) $this->option('homes'));
        $agencies = max(1, (int) $this->option('agencies'));
        $start = microtime(true);
        $this->people($agencies);
        $this->places();
        $this->words();
        $dropped = $this->dropIndexes();

        for ($from = 1; $from <= $homes; $from += self::STEP) {
            $this->homes($from, min($homes, $from + self::STEP - 1), $agencies);
            $this->line(number_format(min($homes, $from + self::STEP - 1)).' homes after '.round(microtime(true) - $start).' s');
        }

        foreach ($dropped as $sql) {
            DB::statement($sql);
        }

        DB::statement("select setval('listings_id_seq', (select max(id) from listings))");
        array_map(fn (string $table) => DB::statement("vacuum analyze {$table}"), ['listings', 'search_homes', 'listing_media', 'place_suburbs', 'users']);
        $this->info(number_format($homes).' homes in '.round(microtime(true) - $start).' seconds, '.DB::selectOne('select pg_size_pretty(pg_database_size(current_database())) as size')->size.'.');

        return self::SUCCESS;
    }

    private function people(int $agencies): void
    {
        DB::statement("insert into users (name, email, created_at, updated_at) select 'Agent '||n, 'agent'||n||'@example.test', now(), now() from generate_series(1, ?) n", [$agencies * 5]);
        DB::statement("insert into agencies (name, owner_id, created_at, updated_at) select 'Sample Agency '||n, n, now(), now() from generate_series(1, ?) n", [$agencies]);
        DB::statement("insert into memberships (user_id, role, agency_id, status, approved_at, created_at, updated_at) select n, case when n <= ? then 'agency' else 'agent' end, 1 + (n - 1) % ?, 'active', now(), now(), now() from generate_series(1, ?) n", [$agencies, $agencies, $agencies * 5]);
        DB::statement('update users set last_role = (select id::text from memberships where user_id = users.id limit 1), email_verified_at = now()');
    }

    /** 15,000 suburbs, close to what Australia has. A few are big, most are small. */
    private function places(): void
    {
        DB::statement("
            insert into place_suburbs (slug, name, state, postcode, lat, lng, homes)
            select 'town-'||n||'-'||lower(state)||'-'||code, 'Town '||n, state, code, lat + random() * 4, lng + random() * 5, 100
            from (select n, (array['VIC','NSW','QLD','WA','SA'])[1 + n % 5] as state, lpad((1000 + n % 7000)::text, 4, '0') as code, (array[-38.5,-34.5,-28.5,-33.5,-36.0])[1 + n % 5] as lat, (array[141.0,147.5,149.0,115.5,136.0])[1 + n % 5] as lng from generate_series(1, 15000) n) t");
    }

    private function words(): void
    {
        DB::unprepared("
            drop table if exists load_words;
            create unlogged table load_words as select n, to_tsvector('english', concat_ws(' ', 'light and space for the family', (array['near the beach','close to school','quiet street','river views','big garden','city lights','new kitchen'])[1 + n % 7], (array['with a pool','with a shed','with a study','with solar panels','with a deck'])[1 + n % 5], 'code' || n)) as words, 'Light and space '||n as headline from generate_series(1, 3000) n;
            create unique index on load_words (n);
            drop table if exists load_features;
            create unlogged table load_features as select f, array_remove(array[case when f & 1 > 0 then 'Pool' end, case when f & 2 > 0 then 'Shed' end, case when f & 4 > 0 then 'Study' end, case when f & 8 > 0 then 'Garage' end, case when f & 16 > 0 then 'Balcony' end, case when f & 32 > 0 then 'Heating' end], null) as features, 0 as marks from generate_series(0, 63) f");

        foreach (DB::table('load_features')->get() as $one) {
            /** @var list<string> $features */
            $features = array_values(array_filter(explode(',', trim((string) $one->features, '{}'))));
            DB::table('load_features')->where('f', $one->f)->update(['marks' => Marks::of($features)]);
        }
    }

    /** @return list<string> the words that make them again. Filling first and building after is many times faster. */
    private function dropIndexes(): array
    {
        $all = DB::select("select indexname, indexdef from pg_indexes where schemaname = 'public' and tablename in ('listings', 'search_homes', 'listing_media') and indexname not like '%_pkey' and indexname not like '%_unique'");
        array_map(fn (stdClass $one) => DB::statement('drop index "'.$one->indexname.'"'), $all);

        return array_values(array_map(fn (stdClass $one): string => (string) $one->indexdef, $all));
    }

    /** 15 of 100 are on the market, as many as all of Australia has when there are 5 million. The rest was sold or let in the last years. */
    private function homes(int $from, int $to, int $agencies): void
    {
        DB::statement("
            create temp table load_now on commit preserve rows as
            select n as id, r.market, s.slug, s.name as town, s.state, s.postcode, s.lat + random() * .03 as lat, s.lng + random() * .03 as lng, 1 + floor(random() * 5)::int as beds, 1 + floor(random() * 3)::int as baths, floor(random() * 4)::int as cars, 200 + floor(random() * 1500)::int as land,
                (array['House','House','House','Unit','Apartment','Townhouse','Villa'])[1 + floor(random() * 7)::int] as category, case when random() < .1 then null when r.market in ('rent', 'let') then 300 + floor(random() * 900) else (300 + floor(random() * 1700)) * 1000 end as price,
                1 + floor(random() * ?)::int as agent, now() - random() * interval '30 days' * case when r.market in ('buy', 'rent') then 4 else 60 end as since, lf.features, lf.marks, 1 + floor(random() * 2999)::int as w, 1 + n % 180 as number
            from generate_series(?::int, ?::int) n cross join lateral (select floor(random() * 64)::int as f, case when h < 10 then 'buy' when h < 15 then 'rent' when h < 75 then 'sold' else 'let' end as market from (select abs(hashint4(n)::bigint) % 100 as h) mixed) r
            join load_features lf on lf.f = r.f
            join place_suburbs s on s.id = 1 + (n * 7919::bigint) % 15000", [$agencies * 5, $from, $to]);
        DB::statement("
            insert into listings (id, agency_id, agent_id, external_id, source, kind, is_rental, category, status, street_number, street, suburb, state, postcode, price, rent_week, beds, baths, cars, land_m2, headline, description, features, sold_on, sold_price, published_at, created_at, updated_at)
            select id, 1 + (agent - 1) % ?, agent, 'L'||id, 'feed:'||(1 + (agent - 1) % ?), 'residential', market in ('rent', 'let'), category, case market when 'sold' then 'sold' when 'let' then 'let' else 'active' end, number::text, 'Sample Street', town, state, postcode, case when market in ('buy', 'sold') then price end, case when market in ('rent', 'let') then price end, beds, baths, cars, land,
                'Light and space', repeat('A sample description of an invented home. ', 6), to_jsonb(features), case when market in ('sold', 'let') then since::date end, case when market = 'sold' then price end, since, since, since from load_now", [$agencies, $agencies]);
        DB::statement("
            insert into search_homes (listing_id, market, status, kind, category, price, beds, baths, cars, land, suburb, state, postcode, exact, next_visit, since, card, agent_id, agency_id, ended_on, place, features, marks, words)
            select id, market, case market when 'sold' then 'sold' when 'let' then 'let' else 'active' end, 'residential', category, price, beds, baths, cars, land, slug, state, postcode, true, case when market in ('buy', 'rent') and random() < .3 then now() + random() * interval '12 days' end, since,
                jsonb_build_object('id', id, 'beds', beds, 'baths', baths, 'cars', cars, 'kind', category, 'land', land, 'slug', number||'-sample-street-'||slug||'-'||id, 'agent', 'Agent '||agent, 'agency', 'Sample Agency '||(1 + (agent - 1) % ?), 'bonus', null, 'price', case when price is null then 'Contact agent' else '\$'||price end, 'status', case market when 'sold' then 'sold' when 'let' then 'let' else 'active' end, 'suburb', town, 'address', number||' Sample Street, '||town||' '||state||' '||postcode, 'headline', w.headline, 'agencyLogo', null, 'agentPhoto', null, 'colour', null, 'photoCount', 3, 'photos', jsonb_build_array('/media/s/x/1-m.webp', '/media/s/x/2-m.webp', '/media/s/x/3-m.webp'), 'statusLabel', case market when 'sold' then 'Sold' when 'let' then 'Let' else 'For sale' end),
                agent, 1 + (agent - 1) % ?, case when market in ('sold', 'let') then since::date end, point(lng, lat), features, marks, w.words from load_now join load_words w on w.n = load_now.w", [$agencies, $agencies]);
        DB::statement("insert into listing_media (listing_id, kind, source, source_key, position, status, place, path, width, height, created_at, updated_at) select id, 'photo', 'x', md5(id::text||p)||md5(p::text), p, 'ready', 's', 'x/'||p, 1200, 800, now(), now() from load_now cross join generate_series(1, 3) p where market in ('buy', 'rent')");
        DB::statement('drop table load_now');
    }
}
