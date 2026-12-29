# Sprint 71: leads with four forms, and the share window

## Leads that people send

- Four forms: buyer and tenant (an agent, one of the homes of that agent, budget, when, and more), seller and investor (kind of property, address, value, when, how the home is used now, and the agent they would like).
- **Save as draft** or **Submit**. A draft belongs to its writer alone, and goes after 30 days.
- **A code to the mobile of the person** before anybody hears of them (`referrals.code`, on). It needs the text service; without it the lead goes out without a code. On a test server the test code works.
- The agent sees a first name, a suburb and the answers, on the page Leads, and accepts or rejects. Name, number and address come after a yes. When the agent of a buyer or tenant says no, SRE finds another one, and the sender hears it.
- Seller and investor go to SRE first. SRE sees which agent they would like, and asks with one press. After a yes the agent makes the listing from it, with the right kind of property.

## Share window

- The eight ways of the old website, the link, a QR code to download, and a message to a member of SRE. Visits through Pinterest and members are counted in My shares.

## Server

- The app has 60 seconds to start before a missing answer counts. On 29 December a busy server needed 32.

## Database

Adds only: `referrals.details`, `home_id`, `home_words`, `wish_id`, `proved_at`.

## Tests

`ReferralsTest`: accept before a number, reject, draft, code.
