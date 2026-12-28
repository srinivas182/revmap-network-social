# Sprint 59: the seller bonus with eight levels

**Asked by Srini, 28 December:** eight levels with default percentages, so the team can test. The lawyer looks at it, and then the numbers are adjusted.

## What others do

| Who | What they pay for a referred seller | What is missing |
|---|---|---|
| Referral sites for agents | The agent pays a share of the commission to the site | The person who knew the seller gets little or nothing |
| Agencies with a gift card | A fixed card for a neighbour | Not written down, and nobody can follow it |
| Agent networks abroad | Shares over several levels, for agents only | Hard to see what comes from where |
| SRE now | The fee is agreed before, the invoice goes out by itself, and each level sees its part | A yes from the lawyer |

## What it does

1. SRE offers a referred seller or investor to an agent. The agent sees the lowest fee (0.25% of the sold price, a setting), may write a higher one, sees an example in dollars, and agrees.
2. The home is sold: the agent gets an invoice, to pay in 14 days. Without a sold price it waits, and SRE sees that. The invoice is never taken from a saved card by itself.
3. The invoice is paid: what came in, without GST, is divided over eight levels. Level 1 sent the seller, level 2 invited level 1, and so on. To start: 40, 20, 12, 8, 6, 5, 5 and 4 percent. SRE changes them on one page and sees the result for any price.
4. A level with nobody, or with a stopped account, stays with SRE. Parts are rounded down, so never more goes out than came in.
5. After 14 days it is ready. When money goes back, the parts go back.
6. The sale falls through: an invoice that nobody paid is cancelled.

## Safe

- Nobody earns for bringing members. Only a sold home brings something.
- Two switches: "Seller bonus" and "Seller bonus in wallets". While the second is off, parts are shown and no wallet changes.
- Both stay off on the real site until the lawyer, the accountant and Wes say yes.
- With the default numbers all of the fee without GST goes to members when all eight levels exist. SRE keeps only the levels with nobody. Decide this before the launch.
