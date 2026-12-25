# Sprint 23: Reports and data

## What people can do
- **Everyone** reads prices, rents and sales on each suburb page, with who published them and until when.
- **Owners** get a price range from homes that sold (`/price-range`). They see every sale, take out one that is not like theirs, correct the facts, and say when a sale is wrong. A home they keep is only for them.
- **Everyone** reads how good the ranges are (`/price-range/how`). The test runs each week.
- **Agents and agencies** make a price report, a home report, or a team report (`/reports`), as a page, a PDF or a link.
- **SRE** has one page with income, rewards, growth, CRM links and help desk by month (`/admin/reports`), and one for the official files (`/admin/market`).

## Rules
- A range needs 5 sales or more, and is not shown when prices differ too much. Then we say why.
- We look at 12 months in the suburb, then 24, then suburbs within 6 km. Beds, land, distance and date decide how much a sale counts.
- **The test**: for each home sold in the last year we make a range with only the sales known the day before. A state shows ranges only when 50 homes were tested and 60 of 100 sold within 15% of the middle.
- One sale that comes from the agent and the government counts once. A price that an agent hides is never used.
- A range is never put on the page of a home that an agent sells.
- It is not a valuation. The page, the report and the PDF say so.
- A report keeps the numbers of the day it was made. A link works 90 days and can be switched off. A team report has names of colleagues, so it has no link. A home report has no names of buyers.
- Income is without GST and after refunds. Rewards are read from the ledger. Two checks prove it: the ledger is read again, and each payment with rewards is compared with it.

## Official files
| File | Publisher | Licence |
|---|---|---|
| Middle prices of houses, units and land, Victoria | Valuer-General Victoria | Creative Commons Attribution 4.0 |
| Middle rents, Victoria | Homes Victoria | Creative Commons Attribution 4.0 |
| Every sale, New South Wales | Valuer General NSW | Creative Commons Attribution |

Other states sell their data. SRE can add any list as CSV, with its publisher, licence and page.
Victoria publishes middle prices and not single sales, so ranges there need our own sales or a licence.

## Settings for SRE
`market.least-sales` 5, `market.months` 12, `market.widest` 60%, `market.least-close` 60, `reports.share-days` 90. Switches, all Off: `market.prices`, `market.range`, `reports.make`.

## Code
Module `Market` gives `PriceRange` and `SuburbFacts`. `Reports` makes sheets: one form for the page, the PDF and the link. A module adds its numbers for SRE with `figures()` (`App\Platform\Reports`).

## Not tried yet
The real files: their pages can not be reached from the build machine, so the readers follow the published layouts. A lawyer has not read the words.
