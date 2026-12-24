# Sprint 5: Search and map

| Part | Done when | Proof |
|---|---|---|
| 5a Search and filters | No result ever breaks a chosen filter | `SearchTest` compares 120 random searches over 150 random homes with a plain check of each home |
| 5b Map | Smooth on an older phone | The server joins close homes, so a phone draws few markers. Not tried yet on a real older phone or with a real map provider |
| 5c Plain words | Test phrases give the right filters, and people can correct them | `SearchTest`, 22 phrases. Every filter shows as a button that takes it off |
| 5d Saved searches | New homes arrive once, on time | `SearchTest` |

## Our own database, not OpenSearch, for now

The plan asked for a separate search server. We measured first, with 500,000 made-up homes on a small machine with 2 processors:

| Search | Time |
|---|---|
| Suburb, price, beds, cheapest, words, open times | 1 to 15 ms |
| Everything at once: price, beds, baths, cars, 3 features, 2 types left out | 220 ms |
| Drawn area | 50 ms |
| Map of a city | 14 to 31 ms |
| Map of a whole state | 250 to 400 ms |

This was one person at a time. Many people at once is tested in sprint 14. All pages use the `SearchEngine` contract, so OpenSearch can take its place without changing a page. Look at it again when a normal search passes 300 ms, or at 2 million homes.

## Rules

- A filter never widens by itself. Homes with no price are shown in their own group.
- A hidden address or hidden sold price never reaches the search table.
- A drawn area finds only homes with an exact place. The others still show in a suburb search.
- A home shows within seconds of a change. Everything is read again at 3:30 each night.
- Plain words: our rules read them first. AI, when on, may add only features, types, rooms and words, never a price or a place. SRE pays, up to a daily limit.
- Each home is told once for each saved search. A price that drops into the search counts as new. Every email has a one-press stop.

## Before going live

1. **Addresses.** Download G-NAF Core from Geoscape, then run `php artisan places:load GNAF_CORE.psv --state=VIC`, and `php artisan search:rebuild`. Geoscape brings out new files during the year. Its licence needs the credit line on the search page, and forbids using the addresses to send mail.
2. **Map.** Choose a map provider, and put its style address in Switches and settings. Check that the key works only on our own website, because visitors can see it.
3. Turn on the five search switches. They are Off.

## Not in this sprint

School zones, because each state gives them in its own way and we have no source yet. The property page is sprint 6, so cards lead nowhere until then.
