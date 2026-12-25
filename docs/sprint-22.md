# Sprint 22: Early Access, Boost, Featured and results

## What people can do
- **Buyers** pay once for Early Access and see homes before everyone else. It ends by itself. They choose suburbs, price and beds, and hear it at once when a home fits.
- **Agents and sellers** put a home in Early Access, choose the days, and invite people by email. The home then becomes Coming soon, and then live, by itself.
- **Boost** puts a home on top of the first page in its postcode, where it fits the search. The bonus for people who share it goes up too.
- **Featured** is a large place above the results in one postcode, at one fixed price. All who buy it get the same share.
- **Results** show people who looked and asked, and the place in search, before and after, for each day.
- **SRE** sees what was bought, how often it helped, and money it owes.

## Rules
- A home in Early Access is never in search, on suburb pages, in the sitemap or in an email to others. Without a key, the link shows the suburb and the day only.
- A key is: a membership, an invitation for that home and that email, or being the person who sells it. The page, a visit, an enquiry and an offer all ask the same door (`Listings/Contracts/EarlyDoor`).
- A home can not stay hidden by mistake: each one gets an end when it starts, and the clock runs also when the feature is off.
- A paid place always says Boosted or Featured, never shows a home that does not fit, and never changes an order by price.
- At most 3 boosted homes stand on top. Who paid more stands first, and the same price takes turns by the hour.
- A rise under 10% is called "about the same". Then the same days run again for free, once.
- One bill counts once. A refund takes only the days of that bill. If a home went off the site before the money came, SRE gets a line under To decide.
- The app sells nothing here, and names no price.

## Settings for SRE
`boosts.top` 3, `boosts.featured-most` 6, `boosts.helped` 10%, `boosts.again` on, `early.days` 7, `early.soon-days` 3. Prices are under Packages, for Featured also by postcode. Both switches (`boosts.on`, `early.on`) start Off.

## Code
Module `web/app/Modules/Boosts`. It reaches others through `HomeStages`, `EarlyDoor`, `PublicHomes`, `TopPlaces`, `BonusPlan`, `Till` and `LeadFacts`, and gives `EarlyHomes`. The clock is `boosts:clock`, every five minutes.

## Not tried yet
A real payment, real prices, and the share of the bonus with real rules.
