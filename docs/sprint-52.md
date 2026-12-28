# Sprint 52: what the testers found on the first day

77 points in six reports. 62 were right, 9 work as planned, 5 were decisions, 1 waits for a key.

## Serious
- **A role that SRE paused** went on working, because it shared one state with a licence that ended. It now has its own state, `stopped`: every page and every press of it is closed, on the site and in the app, until SRE opens it. A licence that ended still lets an agent go on, as before.
- **The payment page.** When Stripe refuses a way to pay that is not switched on there, or a customer from older keys, we try again with a card and a new customer. With a test key the page says what Stripe said. The test on the Integrations page now opens a real payment page of one dollar and closes it.
- **Moments, Share it** opened an empty page: the posts for each place were missing.
- **A press that asks "Confirm it is you"** was lost without a word. The person now hears that they have to press once more.

## Forms and search
One rule for phone numbers, `PhoneNumber`. What was wrong goes away as soon as someone changes it. Search in My listings and All listings takes any part of an address in any order. Filters for type, sale or rent, and agent. Open homes: no past days, and the message says what is wrong.

## New
Land in acres, hectares and square feet; features in groups; photos by dragging; the same address stops at the first step; who bought the home (only the agency sees it); the days of a phased release on the package page; an agent asks an agency and the owner says yes or no; many CRM files at once; the name of another CRM; FTP details by email, never with the password; an agent we do not know is not asked about, and gets their homes when they join.

## Decided by the owner, 28 December 2026
Free address file first, no Google. Paying at publishing stays; a monthly bill only for an agency that SRE trusts. Kinds of agent stay separate roles, shown together when joining. No monthly package at launch. A community role may stand beside other roles.
