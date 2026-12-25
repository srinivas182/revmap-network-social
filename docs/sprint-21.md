# Sprint 21: Make an offer

Switch, Off: `module.offers`. It also needs `offers.advice`, the name of the lawyer who approved the words and steps.

## What it does
- **Set-up** (`/offers`): the agent, or an owner who sells alone, chooses a home and a day. Everything else has a usual choice: what buyers see of the others, the rule for late offers, if the seller may say yes early, deposit, settlement, conditions and ID.
- **A buyer** presses Make an offer on the page of the home, on the web or in the app: price, terms, check. They can make it better or take it back, and always see where it stands.
- **The board** for the agent and the seller: every offer side by side with its terms, plain facts (Highest, No conditions, Settles first), how the highest price went, and everything that happened.
- **The yes** comes from the seller. When the seller is on SRE they say it here and the agent can only suggest. Otherwise the agent writes how the seller said yes.
- **When it falls through**, the other offers still stand and the seller chooses again.
- **Record**: a PDF with the rules, each version of each offer and every step.
- **SRE** looks only at an offer that may not be real, or at a record for a dispute.

## The same rules for every buyer
- The rules are written once (`Rules`) and shown in the same words to buyers, the agent and the seller. They cannot change after opening.
- What a buyer sees of the others is decided in `View::others` and nowhere else: nothing, the number, or the number and the highest price. Never a name.
- The clock of the server decides. A late offer gives everyone 10 more minutes, for 2 hours at most, or the round closes on time.
- The time can only move later, and every buyer hears it at the same moment.
- As it is set now, a price never goes down and an offer that was taken back does not return in the same round, so nobody can lift the highest price for a while.
- The agent of the home and its seller cannot offer. An offer from a browser that the seller or agent also used stays out of the numbers until a person at SRE has looked.

## What HQ can change
| Rule | Default | Where |
|---|---|---|
| Offers in a state | Open in all | Admin, Offers |
| Buyers may see the highest price in a state | No, in all states | Admin, Offers |
| Minutes that a late offer gives | 10 | Settings |
| Most hours that late offers can add | 2 | Settings |
| Buyers may lower their price | No | Settings |
| Buyers may offer again after they took an offer back | No | Settings |
| Days until the ID of buyers is deleted | 90 | Settings |

A round keeps the rules of the day it opened. Offers are free with every package; a price can be added as a product later.

## Records and privacy
- `offer_versions` and `offer_steps` cannot be changed or deleted; the database refuses it.
- ID is encrypted. Only the agent and the seller open it, each opening is in the record, and it is deleted 90 days after the round ended (`offers.id-days`).
- When a buyer closes the account, the record keeps "Buyer 2" and loses the name.
- SRE never holds a deposit, makes no contract, and says so to everyone.

## For the lawyer
The rules, the words beside the box, and the steps, for each state. Also: may the highest price be shown to other buyers, must each offer be on paper as well, and what an agent must do with an offer after the home has a buyer.

## Not tried
A real sale, real ID papers, real mail, real phone alerts, and many buyers at once in the last minute on a real server.
