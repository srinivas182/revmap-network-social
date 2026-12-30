# Sprint 78: Early Access in three steps, 30 December

Wes, 30 December 2026: a campaign of 25 days in three steps.

1. **Agents first.** Agents and buyers agents, as part of their subscription. Paid members wait.
2. **Paid members too**, and the people they invite.
3. **Everyone**, until the home is sold or taken off.

## What is new

- **One slider with two handles** under Choose a package and on the page of the home. It is locked after Save, and Edit opens it. A step can get shorter, never longer. In the last 24 hours before the next step nothing changes.
- **A report for each step**: opened, saw all photos, asked, booked a visit, started and made an offer. People are codes until they write.
- **A member invites somebody to one home.** 10 invitations a day. A guest sees 3 homes at most, from all members together, and the same home counts once. The first invitation that is accepted counts, and it goes through the member's own link, so it counts like any other share.
- **Homes by suburb**: how many in each step, what sold and the days it took. Never an address.
- **Coming soon** is off. The agent can switch it on for a home. People then read the suburb, the bedrooms and the opening day, and nothing else.
- **The number of the member and the time across each photo and floor plan** (`early.mark`), built and off until Wes has seen the picture. No menu, no dragging and no print on these photos. It cannot stop a screenshot, but the screenshot says who took it.
- The rules stand in the terms of use, on the rewards page and on the Early Access page. A lawyer reads them before launch.

HQ sets the days: campaign 25, step 1: 5, step 2: 7.

## What the walk found, and mended

- "Saw all photos" was never counted on a computer. Now it counts when each photo stood large on the screen.
- The link of an invitation carried the address of the home in its title. It says "A home in Geelong" now.

## Waits

Paying in full at the start, the SNB that grows each day and money back for unused days come with the commission sprint.

## Database

`early_runs` and `early_invites` are new. `home_phases` and `home_phase_plans` have two more columns each. Only added. Homes that are in Early Access now go on in step 2.

## Leaders and the gap

Portals sell "coming soon" as an advert, and private networks of agents keep homes for agents only. Here the agent sees what each group did, and members can bring a buyer.

## Tests

`EarlyStepsTest`: eight tests, with wrong entries. Walked on a computer and a phone.
