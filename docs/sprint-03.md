# Sprint 3: Listings and Eagle

| Part | Done when | Proof |
|---|---|---|
| 3a Listings and statuses | Every type and status change works, and wrong steps are blocked | `ListingsTest` |
| 3b CRM feed | A change shows within 2 minutes; the same file twice makes no difference | `FeedsTest`. Load try: 1,000 agencies sent 5,000 listings at once, all applied in 23 seconds with 2 workers |
| 3c Photos and floor plans | One bad photo never stops a listing | `ListingsTest` |
| 3d Add Listing | An agent adds a complete listing in under 5 minutes | Walked in a browser on phone and desktop sizes |

**Not accepted yet for Eagle itself.** The reader is built and tested with standard ReaXML samples. Real Eagle files must pass before the first agency relies on it.

## How a feed works

1. A file comes by private link, by FTP folder or by hand. It is kept exactly as it came for 90 days.
2. It is split into listings. Each agency has its own lane, so one never waits for another.
3. Listings are matched by the CRM's own number and changed only by a newer time. File names do not matter.
4. A missing tag means no change. A short "sold" update keeps the photos and words.
5. The CRM owns address, price, words, photos, open times and status. SRE owns the package and bonus, and a feed can never set them.
6. A property type we do not know shows as Other, with a question on the listing.

## Photos

Each photo is its own job with 5 tries. It is turned upright, resized to 480, 960 and 1920 wide, and saved as WebP without location details. Files go to Cloudflare R2 when Admin has switched it on, and to the server until then. Put a cache in front of `/media`; every address may be kept for a year.

## Drafting

With the AI assistant on, the draft uses only the facts in the form. With it off, a plain draft is made from the same facts. A person always publishes.

## Still to come

FTP server for Eagle's push (sprint 4, with the agency's own connection steps), address look-up (sprint 5), the public property page (sprint 6), and sellers adding a home alone (sprint 20).
