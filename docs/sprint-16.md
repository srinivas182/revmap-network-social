# Sprint 16: reward rules

Off until Admin turns it on: **Rewards** (`rewards.on`). No rule is live, and no percentage in the code is approved. **Start from three drafts** fills in the sample figures of the business plan, marked as not approved.

## Before a rule can start

1. Written legal advice. Admin writes in the settings who gave it and when. Without it no rule starts.
2. The rule was tried on past payments, as it is now.
3. No other live rule divides the same money.
4. A second person at SRE agrees, when that switch is on.

## A rule

Which money (a listing package, an advert, credits; the whole price, the listing fee or the social fee), who earns which percent, when it is earned, how many days it waits, for how many months, and who must say yes. The parts must be 100%.

A rule for homes can be for some states only. The law on paying people without a real estate licence differs: ask the lawyer about each state, about sharing an agent's commission, and about referral selling.

The page shows an example while you type. The same code makes the example, the try-out and the real reward, so they cannot differ. Members read the rule in words that are made from the rule itself.

A live rule never changes. A change is a new version. What was earned keeps its own rule.

## Money

- Only money that really came in, without GST: also later payments and monthly bills.
- When a package price has two percentages, the social fee is the second one. When it is one amount, a setting says how much of it is social (50%).
- Cents are divided so that all parts together are exactly the payment. What nobody earns stays with SRE, with the reason.
- A refund takes the same part back from everyone, also when rewards are switched off. If the refund fails, it comes back. A disputed payment is held until the bank decides.

Worked example, in the tests: an advert of $330.00 is $300.00 without GST. 20% is $60.00, and SRE keeps $240.00.

## Who gets the credit

- **Introducer:** who introduced the agent; if nobody did, who introduced the owner of the agency. Up to three steps, but the page warns about more than one: ask the lawyer.
- **People who shared:** opened, asked, booked, came, bought. A link counts for 90 days. A link to this home counts before a link to another page.
- The rule says if it goes to who brought the buyer or to everyone by points, and what happens when two people shared with the same person: the first, the last, or both the same.
- People of the selling agency earn nothing as sharers, unless the rule allows it.
- If nobody is marked as the buyer, but people came through shared links, SRE is asked. Nobody loses a reward because an agent forgot.
- The member sees why, and never who the buyer is.

## What is held

Their own purchase, the same browser or phone number as the customer, a colleague of the customer, one browser with many names, a sudden crowd on a link, a stopped account, a disputed payment. A sign never takes a reward away: a person at SRE looks at it, and nobody decides about their own.

A visitor is a random number in their browser, changed so it cannot be turned back. It is kept with a step about a home only when they came through a shared link.

## For other modules

- `billing.received` and `billing.changed` say that money came or went. `Receipts` tells how much.
- `ShareTrail` tells who brought whom to a home.
- `reward.bonus` keeps the bonus on the card of a home equal to what is set aside for sharers.

The next sprint puts ready rewards in a ledger and a wallet. Until then nothing is paid out.
