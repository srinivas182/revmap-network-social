# Sprint 68: offers set up in steps

Point of the team on 29 December: Pooja 17, with pictures of an offer campaign in seven steps.

## What we built

One page with six steps in place of one window. Each step is kept by itself, also when something is missing, so an agent can go on tomorrow or on a phone.

1. **Way to sell**: private treaty, tender or expression of interest. And how much a buyer gives: express interest, show intent, or serious buyers.
2. **Sales team**: up to three colleagues. They see and answer the offers of this home, and hear of each offer. Whoever leaves the agency is out at once.
3. **Conveyancer** of the seller. Locked in the database. Only the chosen buyer gets it.
4. **Time**: opens at once or on a day, closes on a day, countdown on or off, more time after a late offer, and whether the seller may say yes early.
5. **Rules**: what buyers see of the others, news to buyers when an offer comes, deposit, days, conditions, ID, and a note.
6. **Preview**: what a buyer sees, what happens when, and every choice with Change beside it.

- A tender is sealed: nobody sees the others, it closes on time, and nobody is chosen before.
- Express interest asks a price and a few words. Serious buyers always give ID and the name of their conveyancer.
- Drafts stand on the Offers page.

## What we did not copy, and why

The pictures call one kind of offer “legally binding”. In Australia the sale of a home needs a signed contract, and the rules differ by state. So SRE says on each step that an offer is not a contract. A lawyer should confirm the words before go-live.

## Tests

`OffersTest` (2 new), `FreshStartTest` (one table more).
