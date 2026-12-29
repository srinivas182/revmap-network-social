# Sprint 74: property pulse and engagement score

## What leaders do, and where they fall short
- **realestate.com.au and Domain** give agents views, saves and enquiries for a listing. Which member seems serious is not in it, and a seller waits for the agent to send it.
- **The old SRE site** had a Property Pulse page with counts, and a list for scoring.
- **Ours:** every number on one page, for the days you choose, with a score whose points anyone can read, and as PDF, Excel and CSV.

## What is built
1. **Property pulse** (`/pulse`): all homes side by side, the busiest first.
2. **The report of one home** (`/pulse/{home}`), also from the page of the listing and from My home: page opened, saved, shared, inspection times, photos, floor plan, video, map, documents, cost to buy, Call and enquiries. Day by day, by time of day, by day of the week, by way of sharing.
3. **Engagement score**: members with a code, Hot, Warm or Looking, what they did, and how the points work. The same thing counts three times a day at most.
4. **Privacy**: a code and never a name. The code differs for each home. The seller sees activity and nothing about single people. Deleted after a year, and with the account.
5. A part of the page counts after two seconds on the screen. The people who sell the home, SRE staff and robots do not count.

## Before it opens to everyone
The privacy policy must say that SRE counts what signed-in members do on the page of a home. For the lawyer.

## Database and switch
Adds `home_pulses`. Switch `module.pulse`, off until HQ opens it. On a test server it is open.
