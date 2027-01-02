# Sprint 117.3: links that show who an agent is, and help when ABN Lookup is off

Asked by the client on 3 January 2027.

## Three links
- Agents, agencies and property managers give three links with their licence: the state register, their profile on realestate.com.au or Domain, and their page on the agency website. All three are needed. Buyers agents give two, because the portals have no profile for them.
- Each link is checked: the register must be a government page, the profile must be on one of the two portals, and the agency page must be a normal public website. The site never opens the links itself.
- SRE sees them between Licence and Files. The agency sees them in Team, before it says yes.
- Nobody who is approved already is stopped. They are asked at their next renewal.

## ABN help
- On the approval page: Open ABN Lookup, Search Google, Ask AI, and Ask the register again.
- AI gets the 11 numbers of the ABN and nothing else. It must name a page that it found. Its answer is a hint: it is never saved as the register and never approves.
- It counts in the daily and monthly limits of free AI help.

## Not built
- Who may use one company ABN, and how network rewards are paid to people under it. The client wants to talk about this first.
