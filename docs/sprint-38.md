# Sprint 38: buyer tools

Switches, both Off at first: **Calculators** (`module.tools`) and **Check a home** (`tools.checks`).

## Calculators (`/calculators`, no account needed)
- **Buying:** stamp duty for all eight states and territories, for a home to live in, a first home or to rent out; deposit, other costs, and what someone needs in all. Lenders mortgage insurance is named, not counted.
- **Loan:** month, two weeks or week; interest over the whole time; something extra each month; the same loan with a rate 3% higher.
- **Selling:** our packages for that price, and the part that is the bonus for people who share.
- The tables were read on 26 December 2026 on the pages of the states. New South Wales came from an accountant's page that restates Revenue NSW, because its own page could not be read; Tasmania from a page that restates its State Revenue Office. HQ keeps the tables at `/admin/duty`; after each 1 July they come into To decide.
- In the code, not in the tables: the formula of the Northern Territory and the rules for first homes. For a first home in New South Wales from $800,001 to under $1,000,000 we say "less than", because we did not find the exact formula. The part that a first home in Victoria pays between $600,001 and $750,000 is worked out as a straight line.
- Not counted: buyers from other countries, pensioners, farms, land, off the plan.

## Check a home (`/home-check/{home}`)
- 24 things in five parts, one press each: good, okay, problem. A few words and photos for each.
- Works with a weak signal: everything is kept on the phone and goes on by itself. The page must be open before the signal goes.
- Private. People in the same folder may read it unless its writer switches that off. Photos are encrypted and never on a public address.
- The agent reads only what the buyer chose, after a yes. A problem has a question ready.
- **Compare homes** (`/compare`): four at most, with each part, problems, stamp duty and what the partner thinks.

## Header
"Compare Agents" stands in the header of every public page, and has the same name in the footer, the phone menu and the search page (Srini, 26 December).
