# Sprint 77: Agent Paid or Seller Paid, 30 December

Wes, 30 December 2026. The word "coupon" is not used. Whoever takes a package picks one of two words, and they are the same everywhere.

- **Agent Paid**: the agent, the agency, or the principal after a look. The package ends when the agent takes the home off the market.
- **Seller Paid**: the seller pays SRE. The package is theirs for 12 months **from the day the home is listed**, with any agent, on SRE only. Off and on again is free in that time. Selling the home ends it.

## What is new

- A seller buys the package first and gives it to an agent after. On the card of their home: the two choices, the package, the price now and later, and one press to pay. SRE must have checked their papers first.
- The agent sees "Seller Paid" in Sellers, in the message that they are chosen, and under Choose a package. They list the home with one press and pay nothing. They cannot be charged by mistake.
- An agent picks Seller Paid under Choose a package. A seller without an account gets an invitation, joins, and lands on the packages.
- The price goes by the price of the home. If the agent lists it for more, the difference is added, as before.
- A package that was never used goes back in one press: all the money, to the card that paid. After the first listing it is used. Something that went wrong can still be told to SRE in Billing.
- Nobody earns from a package until its home is listed. When the seller paid, whoever referred the seller gets the listing bonus.
- Prices, help, questions and invitation texts say the same.

## Waits for an answer from Wes

Paying at settlement. The social bonus for the top five comes in its own sprint.

## Database

`prepaid_packages` is new. `home_sellers.is_to_pay` is new. Only added.

## Leaders and the gap

Private sale sites sell a package to the owner only, and a home that changes to an agent starts again. Portals charge the agent again after each withdrawal. Here one package follows the home and its owner.

## Tests

`RelistTest`: buying first, papers first, money back, Seller Paid by invitation, the referrer of the seller.
