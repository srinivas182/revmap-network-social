# Sprint 109: HQ sees what waits, and finds everything

Asked by Srini on 2 January 2027, on his phone: an agency waited for approval, and he could not find where.

## What others do
Most portals have a list of approvals in a menu, and a search for each list. The good ones show a number, and one search for everything.

## What we built
- “To decide” has a number, in the menu and in the bar at the bottom of a phone. It is the same number as on its page, and only what this person may decide.
- “Approvals” has its own line under People, with a number.
- On “To decide” the new members and licences come first. The kinds stand in rows, with “more”, and nothing is hidden at the side.
- “Find a page” knows other words too: approve, agency, licence, settings.
- **Search everything** at the top of every HQ page: pages, people and agencies, homes, stays, community groups, invoices and the help desk. An agency that waits says so. Staff find only what they may open.

## Notes
- Switch: `control.find`. Off at first, on at the test site.
- A module adds its own things with `finds()`. Nothing is sent to AI, and no search is kept.
