# Sprint 88: what the team found at 6 pm on 30 December

| Who | What they saw | What it is now |
|---|---|---|
| Pooja | After paying for Early Access the page was not found, and the membership was missing | Every role comes back from the bank, and the membership is there when the page opens |
| Pooja, Srajana | Buyers, renters, helpers and groups could not see their invoice | Anyone who paid has Invoices in the menu. Tabs: homes, Early Access, subscription |
| Pooja | The days of Early Access could only get shorter, and were locked for 24 hours | They change both ways, up to the whole campaign. A day that passed stays |
| Pooja | A home marked as sold without a buyer could never get one | "Who bought it?" on the listing, once |
| Pooja | "+1 day" on a sold home gave an error | It says that the package has ended |
| Pooja | A seller did not see the package on My home | A card with the paid days, the money back, and the invoices |
| Neha | A person opened two invitation links, and the first one won | The person who joins can say that it was the other one |
| Sudhir | A yes on papers could not be taken back | "Look at it again", with a reason, until the home is on the site |
| Hitesh | Seller and tenant bonus had eight levels | Six, as on the old site: Socialiser and levels 1 to 5. GST is explained |

## How it is built

- `EventRecorder::now()` runs the waiting listeners of one event at once. Each listener still works once, and the queue tries again when one fails.
- The pages of one bill look for a bill of this person or of an agency whose money they may spend, so no role is asked.
- Levels 7 and 8 stay in the table and are not read. Bonuses that were divided already keep their parts.

## Leaders

realestate.com.au and Domain send a receipt by email and have no page with every invoice for a buyer. Rex and VaultRE keep the buyer of a sold home, but nobody who shared the home hears about it.
