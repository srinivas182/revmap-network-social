# Sprint 107.2: Property assessment, together

Same switch as 107.1: `tools.checks`.

## What it does
- **Rate it together**: people of the same saved folder each rate the home on their own phone. The page shows where they see it at least two steps apart ("Talk about this"). The comparison shows mine, theirs, or both together.
- **Alerts** ("Homes I look at" in the choices for alerts): a home that somebody rated costs less, is under offer, is sold or let. Not for who said "Not for us".
- **A home comes onto SRE**: whoever rated it before, by its address, keeps the marks and photos, and hears of it. It goes into the same folder.
- **How ready a buyer is**: when they write to the agent they may say when they want to buy and how far the loan is. Only if they press it, and only with their yes.
- **What buyers think**, for the agent (listing) and the seller (follow my home): one score, the four parts, what they like and what worries them.
- **HQ, What buyers think** (`/admin/assessments`): quality by suburb, and suburbs where people look at homes that SRE does not have.

## Rules in the code
- The agent and the seller see a total only from five buyers who each switched it on. It is off at first. Before five, not even the number shows.
- HQ sees a suburb from ten people on, and never a name, an address or a single home.
- Words, photos and notes are never in a total.
