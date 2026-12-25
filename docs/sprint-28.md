# Sprint 28: One person, many roles

Two switches under **People and roles**, both Off at first: **Links open in the right role** (`people.right-role`) and **Offer another role on the dashboard** (`people.more-roles`). The page My roles works without them.

## Add a role
- `/roles` is now **My roles**: each role with what it does, what waits in it today, and what it still needs. The role in use is first. Below it are the roles that a person can add.
- With the switch on, every dashboard offers two roles that people like this often add. One press adds a role.
- The app has the same page under More.
- A role that never opened can be removed again by the person. A role with work in it cannot: that goes through Leave, or through SRE.

## No role opens before its check
Agent, agency owner, buyers agent, property manager, community group and advertiser need a yes from SRE first (an advertiser with a live ABN gets it at once). Until then a person can look around, and **every page behind a role check refuses a change**. That is now the rule for new pages too: a route says `early` when it may be prepared before the yes (public page, billing details, an advert that is not paid). A role that is paused for a new licence keeps its work, as before.

A test tries every such address as a new agent, agency owner, property manager and buyers agent.

## A link opens in the right role
Someone who is using the site as a member opens an alert about a lead: the page opens as the agent, and says "Opened as Agent, Bay Realty".

1. The roles that a page is for are on its route (`role:agent,agency`). `role:any` means that the page itself decides.
2. A module can say which role a lead or an offer belongs to (`Module::opens()`). So a person in two agencies gets the right one.
3. When a page says no, the next role of the same person is tried. When no role fits, it stays "not found" and the role does not change.

It never changes the role for a page that refreshes itself, looks ahead, or sits inside another site. It never opens SRE Admin this way (that has its own rule). A press on a button never changes the role: after a change in another tab the person reads which role it needs, and nothing is changed.

The app asks `POST /api/v1/role/for` before it opens a lead, an offer or a sale from an alert or a link.

## Also
- A booked call shows only in the role that has the lead. Before, it was on the dashboard of every role of that person.
- A message such as "Opened as Agent" shows on a page that was opened from outside too.
- An alert about a seller's home opens in the app. Before, it opened the website.

## Not tried
A real phone, and a real alert on a phone that opens another role.
