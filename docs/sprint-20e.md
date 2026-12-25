# Sprint 20e: a sold home helps a group

- SRE can add a charity: name, ABN, page and two managers. The public sees nothing before both managers say yes and a person at SRE looks at the page. Clubs and schools still join by themselves.
- The seller of a home picks a group, on the web or in the app, and what people see: the name with the live total, only the name, or nothing.
- When the home is sold, SRE gives a sum from its own part. `groups.gift` is the sum for all packages ($50). A package may have its own sum. Rentals give nothing.
- The home keeps the sum its seller saw. A package with a bigger sum makes it bigger, never smaller.
- Sold: the sum is pending in the ledger. After `groups.gift-days` (14), and when money came in for the home, `groups:gifts` moves it to the wallet of the group. The sale is off: the pending sum goes away. No money in 60 days: nothing is given.
- Never more than `groups.gift-most` percent (25) of what SRE keeps from that home: money in, without GST and refunds, less what goes to people who shared.
- The public total comes from the ledger only, and never counts what is pending.
- The group reads the suburb of a home and never the street. When the seller chose "Nobody sees it", it reads neither.
- "Give directly" on a group page opens the group's own website. SRE takes no gifts from the public.

Off until the switch `groups.gifts` is on and `groups.gift-advice` names the lawyer. If it goes off later, a promise stays pending and is kept when it is on again.

Not tried: a real sale, the ABN register, real money. Not decided: $50 and 25% (Wes), the fundraising rules of each state (lawyer).
