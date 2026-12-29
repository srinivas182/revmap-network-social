# Sprint 73: offers, the whole way

From the test team's pictures of an offer campaign.

## What leaders do, and where they fall short
- **Openn, Market Buy, Realtair:** a countdown, a form for buyers and a list for the agent. Prices for agents are only on request, and a buyer often cannot see the rules.
- **realestate.com.au, Domain:** an enquiry, and no offer.
- **Ours:** the same rules for every buyer in plain words, each side decides nothing in secret, a record that cannot be changed, and the state law decides which prices may show.

## What is built
1. **Plans from HQ** (Packages, Taking offers): name, days, kinds of property and price. 0 is free. With none on sale, taking offers is free for everyone. A plan belongs to one home and covers every round until it ends.
2. **Who sees what:** number of buyers, own place, highest offer, all values, offers with no conditions and the countdown. One choice for buyers who offered, one for everyone. Prices only where the state allows them.
3. **The countdown** closes on a day, or starts after 1 to 10 offers and runs 1 to 30 days. The words beside it can be chosen. Reminders at 70% of the time and one hour before, also to buyers who did not send yet.
4. **Only offers with no conditions**, and a deposit as a percentage or a sum.
5. **The form of the buyer** in short steps: price, up to four buyers (also for someone else or a company), loan and broker, deposit and dates, wishes and conveyancer, check. It is kept while they type.
6. **A little more** with one press: $500, $1,000 or $5,000, same terms.
7. **The agent** sees counts by state, the whole offer in parts, and tells the buyer: received, progressed, incomplete (with what is missing) or declined.
8. **A code to the agent's mobile** before a buyer is chosen (setting, on). The home then shows as under offer, and goes back when it falls through.
9. A hand with coins in place of the hammer: this is no auction.

## Database
Only added: `offer_rounds.options`, `offers.details` (encrypted), `offers.progress`, `offers.progress_words`, `offer_versions.deposit_cents`, `offer_drafts` (encrypted), `offer_passes`.
