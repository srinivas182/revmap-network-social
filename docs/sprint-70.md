# Sprint 70: the smaller points of 29 December, and four decisions of the owner

## Decisions of Srini, 29 December

- **Agents join through an agency** (HQ, Role rules, `people.through-agency`, on). The yes of the agency opens the role; SRE does not have to approve it. Off: an agent joins alone, or with an agency.
- **The dashboard opens after the yes** (`people.closed-until-yes`, on). Until then the page with the details says how far it is.
- **Only members can send an enquiry** (`leads.members-only`, off). Many buyers do not want an account.
- **Who pays for a home**: an agent chooses the agency, himself, or "the owner looks first, then pays".

## Forms

- State first, then suburb, then the postcode fills itself, on every form with an address. Weekly or monthly rent, lease, auction day and place, yearly rent and outgoings for shops and offices. A wrong field is shown and scrolled to.
- Agents of a home: drag, arrows, add, take off. The owner can be invited in the last step.
- Checks keep the files and the date that were sent before. An ABN that cannot exist says so.
- Bank details: a signature by hand beside the typed name, kept encrypted. Every change asks again who it is.

## Also

- Someone who paid, when the news from Stripe got lost: we ask Stripe ourselves, and what it says is kept.
- Check-in at an open home with one number for members. No name is shown.
- An owner who gives the home to an agent: the enquiries go along.
- Pilot answers keep what was said before a change, for the agency and for SRE.
- Emails have the blue header and the logo. Sign-in codes go first in the queue `letters`.
- Page data and shared data no longer use the same names (`myRole`, `myCredits`).

## Database

Adds only: `listings.terms`, `pilot_days.before`, `tax_profiles.signed_drawing`.

## Tests

`TestDayThreeTest` (People, Listings), and new ones in Billing, Inspections, Leads, Payouts, Launch.
