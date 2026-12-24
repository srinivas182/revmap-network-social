# Sprint 6: Public website

| Part | Done when | Proof |
|---|---|---|
| 6a Front page | It looks like the approved display, on phone and desktop | Browser walk, `SiteTest` |
| 6b Property page | Everything about a home is on one page, and empty parts are hidden | `SiteTest`, browser walk |
| 6c Agents, agencies, suburbs | Each has a public page | `SiteTest`, browser walk |
| 6d Search engines and sharing | One address for each page, facts robots can read, site maps, personal share links | `SiteTest` |
| 6e Maps and Australian data | Set in Integrations, not in Settings | `MapsTest`, `DataFilesTest` |
| Adverts | Four spots by postcode, always marked | `AdvertsTest` |

## Switches, Off at the start

- **The public website**: Off shows the "opens soon" page and keeps search engines out.
- **Share links** (module): personal links and My shares. Off: people can still share the plain address.

The Terms of Use, Privacy Policy, About, FAQs and Contact pages are always open, because people agree to them when they join.

## Rules

- A hidden address shows no street, no pin and no schools. A hidden price is not in the page, and not in the facts for search engines.
- One home has one address. An old one leads to the new one. A home that has gone says so and is not listed.
- A middle price in a suburb needs 5 or more homes.
- Videos and walk-throughs load only after a press, from YouTube, Vimeo and Matterport. Other links open in a new page.
- Admin writes pages in Markdown. Any HTML is taken out. Every version is kept.

## Adverts

- 4 spots, up to 3 advertisers for each spot and postcode, shown in turn.
- One kind of business once on a page. Real estate businesses cannot advertise.
- Trades that need a licence must show it.
- Seen: half of it on the screen for a second. Nothing about the visitor is kept.
- Pause one advert, a spot, a postcode or all. The paused days are added to the end.
- Buying online comes in sprint 7. The lead form comes in sprint 8.

## Maps

OpenStreetMap (OpenFreeMap, no key), Google Maps, MapTiler, or any MapLibre style address. One at a time.

## Australian data

Admin pastes the download address and switches it on. The worker `worker-data` loads it, and the result shows on the same page. What was there before stays until the new file has been read.

- **G-NAF Core**: all addresses. Credit is shown on the search page.
- **School zones, Victoria**: the GeoJSON files in the yearly zip. Credit is shown beside the schools.

Not tried with the real files yet: they could not be downloaded here. If the columns differ, the page names the columns it found.

## Before going live

1. A lawyer reads the Terms of Use and Privacy Policy.
2. Load both data files on the test server.
3. When the repository is private: add `web/public/brand/home/` and `hero.webp`.
