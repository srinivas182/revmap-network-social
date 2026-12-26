# Sprint 7, part one: packages and payments

All of it is Off until Admin turns it on: **Buying and paying online**, **A home needs a package**, **Discount codes**.

## The four packages, as on the old platform

| Package | First payment | The rest |
|---|---|---|
| Extended Sale (was FlexSale) | A percentage, usually 50% | After 30 days, or when the home is sold or taken off the market |
| Accelerated (was Day Rate) | A percentage | By the day over a set number of days, a little less each day, in whole dollars. Sold early: only the days used. Taken off: the rest is due |
| Phased Release (was Waterfall) | A percentage | As Accelerated. The home starts in Early Access |
| Extended Rent (was FlexRent) | A percentage of the fee, usually 100% | Nothing |

- The fee comes from a table by property price or weekly rent. The first line that reaches the price counts; above the last line, the last line does.
- A line is a fee in dollars, or two percentages: the listing fee and the marketing bonus. By the day they are of the home's own price; for Extended Sale, of the amount on the line.
- A higher price can mean a higher fee. The difference is due at once. A lower price changes nothing.
- A sale keeps the price and the rules of its day. A new price starts on its own day.

**One change in how, not in how much:** the old platform wrote an invoice for every day. We write one at the end of each month and one at the end.

## Options, not part of the old packages

- **Nothing more is charged if the home is taken off the market.** A choice on each package. The starter Extended Sale has it on; Wes can turn it off. A home that comes back goes on with the days that were left. If it is sold after it was taken off, the rest is due.
- **Discount codes**, in percent of the fee or dollars off the first payment, with a last day and a limit.

## From CRM to live

1. A home arrives and waits as a draft. The CRM keeps it fresh.
2. The agency chooses a package for one home or many, sees what is due now and later, and pays on Stripe's own page.
3. The home goes live as the CRM last said, or in Early Access for Phased Release.

Homes already on the site when the switch goes on stay there. If SRE cannot take money, or no package is on sale for that kind of home, nothing is held back. Homes the CRM says are sold or let show without a package.

## Money

- Card, PayTo and direct debit, by Stripe. PayTo and direct debit each have a setting, Off, because Stripe must approve them first.
- We never see or keep a card number. We keep Stripe's own number for it, its kind and its last four digits.
- A payment is believed only when Stripe signed the news, and we asked Stripe again: same bill, same amount, Australian dollars.
- One order for one home at a time. A second payment for the same bill goes straight back.
- A failed later payment is tried again after 1, 3, 5 and 7 days, with an email each time. Then it is overdue: homes stay, new ones wait.
- No saved card: an invoice by email, 7 days to pay (a setting).
- Invoices have numbers with no gaps, GST, the ABNs of the day, and a PDF. A refund has its own number. Admin has a file for the accountant.
- Stripe should send its news to `/stripe/news`: checkout.session.completed, checkout.session.expired, checkout.session.async_payment_succeeded, checkout.session.async_payment_failed, payment_intent.succeeded, payment_intent.payment_failed, refund.updated, refund.failed, charge.dispute.created, charge.dispute.closed, mandate.updated.

## AI credits

Each package can bring credits. Extra packs are sold on the AI credits page. Both go to the purse of the agency.

## Not tried, and not decided

- Stripe was replaced by a stand-in in every test. It must be tried with real test keys before launch, with a card, PayTo and direct debit.
- Stripe lists later PayTo payments without the customer as a private preview, so ask Stripe for it before turning PayTo on.
- An accountant has not seen the invoice and the refund note.
- Wes: prices above $3 million, the final price tables, and the option above.

## Part two: local adverts, Xero and the price page

- **My adverts** (for Local advertisers): choose a postcode, see each spot with its price and who shares it, choose days, write it or let the AI write it, pay once. Nothing renews by itself.
- Three businesses share a spot. A place is kept for 35 minutes while someone pays. If a payment comes after the place is gone, all of it goes back.
- SRE approves every advert. A refusal needs a reason and gives all the money back. If we approve late, the last day moves, so nobody loses a paid day.
- A full spot has a list. The next in line hears first and has two days.
- One email a week before the end, with a link to keep the advert.
- **Admin, Packages:** a price for each spot, and a price of its own for any postcode.
- **Prices** at `/prices`: anyone can type a home price and see the whole fee. It shows once the public site and paying online are both on.
- **Xero** (Admin, Integrations): every 15 minutes, paid invoices, their payments, refunds and later payments go to Xero, each once. A problem shows under Money in Xero's own words. It uses a Xero custom connection, which Xero charges for.

Not tried: Xero's real service. The words we send follow its public format and were tested against a stand-in.

## Part three: Connect Soldly

See [soldly.md](soldly.md).

## Part four: schools

- Every home shows the zones it is in, and the closest schools for young and for older children, with the distance in a straight line.
- Each school has a page: homes in its zone, or within 2 km when we have no zone. Someone can type a school in the search box, add filters and set an alert.
- Admin, **Schools:** the list from ACARA as CSV, once a year. Wes's list of 24 December 2026 has 10,014 schools; 9,869 are open and have a place. It is not in the repository. Load it with `php artisan places:load-schools schools.csv` or on the Admin page.
- Zones are Victoria's only, so far. A school's name must be the same in both files; the Admin page counts how many are.
- ACARA must be credited, and is, on each page. We show no results or rankings: My School does not allow lists that compare schools for business.
