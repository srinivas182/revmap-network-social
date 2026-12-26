# Sprint 35: tools for HQ

## What the leaders do, checked on 26 December 2026

| Who | What they do | Where it falls short |
|---|---|---|
| HubSpot | Drag-and-drop emails with ready parts, saved sections | Changing the template itself needs a paid plan of a higher level. The emails of another website are not in it |
| Mailjet | Drag-and-drop for marketing and system emails, a section can be locked | It is one more tool with its own login, and it does not know what our emails must hold |
| realestate.com.au | Several levels of listing, priced by suburb and by the plan of the agency | Agents call it complex, and the seller cannot see a price list |

## What we built

- **Emails.** All 73 emails of the platform by name, with Edit, View and Test. HQ changes the words, the order and the button. "What happened" (the code, the lead, the bill) can move, but not go.
- **Own emails.** Four starts, seven parts to drag in, pictures, bold, links, first name, undo, the version before the last save, a real preview in two sizes, a test, AI that writes or improves.
- **News.** To everyone with one role: the bell for all, the email only for who said yes. Each email ends with a link that stops it.
- **Packages.** One look for everything on sale, five groups, prices in a table or pasted from Excel, a sum to try before saving, and what the customer sees.
- **Schools and zones.** One page under Integrations, the difference in plain words, and one press to load the zones.
- **Network tree.** From top to bottom, with the plus at the left of a name.

## Rules

- An email never holds code that someone typed. Links go to https or to our own pages, pictures only to ours.
- News is off for a member until they say yes on the Alerts page (Spam Act 2003). The switch is `messages.news`, in the wave of the lawyer.
- The same email goes to the same role once a day.
- Email words stay when the test data is cleared. They are in `FreshStart::KEEP`.
- A new email in the code needs a `key` and a line in `Messages\Library`. A test checks this.
