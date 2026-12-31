# Sprint 95: the first meeting with Wes, and the reports of 31 December, 1 pm

## From Wes (31 December 2026)
| Point | What is built |
|---|---|
| The page is too narrow | The listing form is wider on a computer (5xl), the card of a seller too. A phone is as before |
| Units | Building size only in square metres. Land in square metres, hectares or acres |
| Photos | Every property that is typed here needs four: one large and three beside it (`listings.photos`). A home from a CRM needs one |
| Package cost | `/publish/cost` for agents: kind, sale or rent, value. Each package with its price, Agent Paid or Seller Paid. Copy, email or print for the owner. Nothing is saved |
| Inspections | Next one on top. Order: soonest, latest date, by property. In the listing form only what is still to come |
| Inspection times | Setting `inspections.sign-in`, on. The page of a home, the assistant, posts and moments name no time. Someone signs in, presses Inspect, sees the times and books |

Not here yet: a higher price for who pays later. It needs a percentage from Wes.

## From the testers
- Sudhir: the reason of a lender stands under Invoices for 30 days. A warning about an address goes when the address changes. The address is still in its box when someone comes back.
- Shubham: questions open with a press. A phone number is needed for an advert and a new client. An address that is on SRE becomes that home, and the same address is not added twice. A button says how much of a file has gone.

## Rules
- The sum on the cost page comes from the same rows as the page to publish.
- The API keeps its fields. `times` is empty while the setting is on, and `visits.planned` says how many there are.
