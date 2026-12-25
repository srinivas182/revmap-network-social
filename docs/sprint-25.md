# Sprint 25: AI for all roles

**My helper** (`/helper`, module `Helper`, switch `module.helper`, Off) is one page for every role but the buyer. It has two parts: what it noticed, and what it can explain or write. The first two things also show on the dashboard.

## How it works
- A module adds its own class with `Module::help()` (`App\Platform\Helper\ProvidesHelp`): `signs()` and `topics()`.
- **A sign always has its numbers and a link to the page that proves them.** A test opens each link.
- **Our own words come first.** Each topic has a full answer without AI, free, also without the Anthropic key. "Better words with AI" is a second step that costs a credit.
- An AI answer is thrown away, and the credit comes back, when it has a number that is not in the facts, a link, a promise, or says what a home is worth. For rewards and sharing also anything like "you will earn" (`Made::NO_EARNINGS`).
- Names never go to AI. It reads "Agent 1", and we put the name back.
- "Not now" puts a sign away for `helper.away-days` (7). "Did this help?" keeps the topic and the answer, not the person.
- `helper.tell`: each Monday one alert to the owner of an agency, and one alert to SRE for something unusual, once.

## Who gets what
| Role | Noticed | Explains or writes |
|---|---|---|
| Seller | People who wait, fewer people, no open time, many looked and nobody asked | How is my home doing, what to ask my agent, a message to my agent |
| Socialiser, community | Links opened and nobody asks, quiet links, a reward that was not given | Which three homes to share and why, my rewards |
| Agency, office | Who has most of the people who wait, slower answers, quiet homes, homes that lack something | Summary of the team for a meeting |
| Agent, property manager, buyers agent | People who wait too long, applications nobody opened | |
| Advertiser | Many see and few open, an advert that works | Where to advertise |
| SRE | A payment much larger than usual, a large first payment, one bank account for two members, many payments in one day, many questions about one topic | Summary of what waits |

The help desk already has a draft for each answer (sprint 11), and a seller who sells alone already has drafts in chats.

## Adverts
- **Start from my website:** reads the first page only, over https, never an address inside our network. It fills in the name, phone, kind, headline and line. Nothing is saved until the person sends it, and SRE still reads every advert.
- Postcodes are shown with the number of homes on the site, the most first, where a place is free.

## Settings
`helper.away-days` 7, `helper.tell` on, `payouts.odd-times` 3, `payouts.odd-first` $1,000, and the credits for My helper (1) and an advert from a website (1).

## Not done, not tried
Not in the phone app. A real Anthropic key and a real website are not tried. The signs stop no payment; a person looks.
