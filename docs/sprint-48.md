# Sprint 48: faults of the old site, checked on the new one

On 27 December 2026 Wes reported seven faults of the old site. Each was checked here.

| Old site | New site |
|---|---|
| The suburb shows twice ("Doreen, Doreen") | It could still happen when a CRM or a person writes the suburb behind the street. Fixed: `Listings::streetOnly()` takes it off when a home is saved. "Torquay Road" in Torquay stays. |
| Price markers on the map open no card | A marker opens the card of the home. The chat button covered its price, so the card now stands higher. |
| A new home starts as Draft, and there is no "Make Active" beside Save | New here: when nothing is missing, "Save and publish" stands beside Continue on every step. |
| Saving an active home says "cannot be reverted to Draft" | Cannot happen: a step never sends the status. A test keeps it so. |
| A long file name runs out of its box | Names are cut short with dots, and buyers see "Property Price Statement". |
| Icons under the card are cut off by the bar at the bottom of a phone | This bar is not on the new pages. |
| The floor plan icon does not load | Icons are drawn by the page itself. No picture has to load. |

Also: with payments on, "Publish now" for a home with no package said "Choose a package first" and stopped. Now it opens the packages with that home chosen.
