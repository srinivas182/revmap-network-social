# Sprint 40: connections

## Waiting list by suburb (`regions.waiting`, Off at first)
- `/waiting`: a suburb, an email, what brings them here, and a yes. The link stands where a search or a suburb has no homes.
- One email when a region with that postcode opens. `regions:tell` runs each hour from 9 to 7, at most 1,000 in one round. The address is forgotten 30 days later, or after two years of waiting.
- HQ sees under Regions where people wait, and what they want. So the next region is chosen by numbers.
- The page says the same whether an address waits already or not. The email is encrypted.
- The list of suburbs comes from the address file (G-NAF). A test server knows only the suburbs around Geelong.

## Google Analytics and Meta Pixel (`module.measure`, Off at first)
- Under Integrations, Visitors. Only the ID is needed.
- Nobody is asked anything until the lawyer's name stands in "Who approved the cookie words", a service is on and the switch is on. The privacy policy must name Google and Meta first.
- One question with two equal buttons. Before a yes the browser gets no ID and the page rules (CSP) let nothing in. A no is kept for 180 days. "Cookie choices" in the footer asks again. A browser that sends Global Privacy Control has said no.
- Only public pages. Going to a private page loads it afresh, so nothing of Google or Meta is ever where people sign in, write or pay.
- We send the path of the page, a question about a home and a booked visit. Never a name, an email, a phone number or what someone typed. Meta reads the whole address by itself, so it hears nothing from a page with a search in its address.

## Left out, unless Wes says yes
Freshworks, because the help desk and the CRM links do the same work here. Microburb, because our own prices and the Valuer-General files cover it.

Not tried: a real Google or Meta ID. This workspace cannot reach them.
