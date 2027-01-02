# Sprint 117.1: a card for an owner who rents out

Asked by Shalu (30-2), agreed by Srini on 2 January 2027.

What leaders do: property sites send an owner who rents out to a list of agents or to a form for a call. The owner types
the same things again for each agent, and cannot compare what a year costs.

Ours: in Sell my home the owner chooses Rent, types the home, the rent and the day it is free once, and asks up to three
agents. Each answers with weeks of rent for a new tenant, a part of the rent for looking after the home, and marketing. The
owner sees the cost of the first year side by side, and chooses one. The agent gets a rental draft with everything filled in.

- Homes, and shops or offices. A shop is typed with the rent of a year.
- The agent pays the package. Seller Paid and selling alone are closed for a rental, also on the server.
- The papers say "I may rent out". The home is let: the card says Let.
- Ask SRE answers "How do I rent out my home?".

Database: adds is_rental, rent and free_on to property_cards, and weeks to seller_asks. Rating: 9/10.
