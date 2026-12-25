# Sprint 24: tools for more roles

Everything new is Off behind a switch. The database only gains tables and columns.

## 24a Buyers agents and clients (`Clients`, switch `module.clients`)
- An agent adds a client with a brief: suburbs, kind, price, rooms and the client's own words. The client gets an invitation that works only for that confirmed email.
- The agent sees every home that fits and chooses which ones the client sees. A home from another site can be typed in. The client answers: I like it, maybe or no.
- `clients.needs-paper` (on): the client says yes to the agent's own agreement (PDF) before homes are shared. The yes holds the name, the time and the mark of that exact file. A new file, or a date that has passed, needs a new yes. SRE writes no contract.
- Each morning one alert says how many new homes fit which client.
- Other modules use `Search\Contracts\HomeMatcher`; the filters stay inside Search.

## 24b Applying for a rental (`Rentals`, switch `module.rentals`)
- **Closed until `rentals.advice` holds the name of a lawyer and the date**, and only in the states of `rentals.states`. Victoria is not in that list at the start: it has a prescribed form, and a lawyer must say that ours counts as it.
- One form for every home, encrypted. At most two papers for identity and two for income. Fixed questions only: no box for bonds, disputes, pets or anything else.
- An application is a copy of that day. Steps: sent, being read, short list, offered, yes. A no needs a reason from a fixed list, and the renter reads it. People who apply together get one answer.
- No fee, no offer above the rent, no score and no ranking. Applications show in the order they came.
- Referees get fixed questions by email, without an account. Each look at a paper is in the history.
- Deleted after an answer: `rentals.delete-days` 30, or `rentals.keep-months` 6 when the renter agreed. An unused form goes after `rentals.form-months` 12. When a home is let, everyone who waits gets an answer.
- Not done: the app, the prescribed form of each state as a PDF, and the rental agreement itself.

## 24c Adverts
- One advert in up to 20 postcodes, on one bill, checked once, changed once. `adverts.bundle-from` 3 and `adverts.bundle-percent` 10.
- An offer has an end date and goes away by itself.
- "Go on by itself" (`adverts.may-renew`): the person reads the price 7 days before the end, and the card is asked 3 days before. Never more than the price they read. Same words need no new check. When the card says no, nothing is owed.
- Billing: `Till::again` and `ChargeAgain`, card only, with one key for each bill so it can never be taken twice.

## 24d Ready-made roles
- Agencies: agent, property manager, office manager, sales assistant, leads desk, accounts, marketing. SRE: support, listings checker, money, content, technical. A role can be saved under a name.
- Up to 20 invitations at once. Nobody can give a right they do not hold.

## Not tried
A real card for the next months, a real identity paper, and a lawyer's reading of the rental form and the buyers agent page.
