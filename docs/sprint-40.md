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

## Social accounts (`module.social`, Off until Meta says yes)
- A member connects a Facebook Page with its Instagram business account, or their own LinkedIn profile, once. Under each post of Share and earn stands "Post now" with their accounts.
- Nothing goes out by itself. One press makes one post in each chosen account, also when the page sends it twice. When we are not sure that it worked, we say so and do not send it again.
- We ask only to post. The keys are encrypted, and forgotten when someone disconnects or 60 days after they ended.
- The words are the ready ones of each place, or the person's own. The mark "Ad" stays while they can earn. The link is their own, so My shares counts what works.
- Facebook allows no post to a personal wall and LinkedIn no company page without a contract. For a wall, the Facebook button opens it as before.
- HQ: Integrations, Social places and visitors. Use an app of its own at Meta, so a no there never stops the sign-in. Open it for the team first, film one post for Meta, then ask for the review.
- LinkedIn closes each version of its door after about a year. The version stands in `LinkedIn::VERSION`.

Not tried: the real Meta and LinkedIn. Every test uses a stand-in.
