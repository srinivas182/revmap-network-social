# Sprint 15: phone app

Off until Admin turns it on: **The phone app** (`access.app`) and **Alerts on the phone** (`messages.push`).

## For buyers

- Search in plain words, filters that hold, sold homes, and a map with prices. The next homes load before the end of the list.
- Save homes and searches, make folders, share a folder. The website shows the same at once.
- Ask an agent, write and send photos. Book a visit, change it, cancel it, put it in the calendar, see the way there, and check in with the code at the door. All without leaving the app.
- **Ask SRE** in the app too.

## For agents

- **Today** first: what to do now, with one button for each job.
- Leads with the late ones on top. Call, say how it went, note, reminder, next step.
- Messages with ready answers.
- New leads, messages and visits ring the phone at once.

## Signing in

A code by email or text, or a password. Roles that hold details of other people need a second proof, as on the website. After that, a face, a finger or the phone's own code opens the app. The Security page lists each phone and can sign it out.

- The phone holds one long token in its safe store. We keep only a fingerprint of it. It ends after 180 days without use.
- Face and finger never leave the phone.

## Alerts on the phone

- We ask for them only after a person presses a button that says what for.
- An alert shows its title only, never what someone wrote, because a locked phone can be read by others.
- Quiet hours hold. Each kind can be turned off.
- They go through Expo's push service. It needs one key in Integrations.

## Closing an account

Apple and Google ask for this. In the app under **More**, and on the website at `/close-account`. The person is signed out everywhere, and has 14 days to come back. Then name, contact details, saved homes and coming visits are removed. Leads stay with the agent for as long as the Privacy Policy says, and invoices for as long as tax law asks. An agency owner or someone with an unpaid bill talks to us first.

## How it is built

- `/api/v1` uses the same controllers as the website, so a rule is written once. Each answer has fixed fields (`shared/api/v1.json`). A test fails when a field disappears, because old apps stay on phones for years.
- To force an update: the setting **Oldest version of the app that may be used**.
- A link to a home, message, visit or lead opens the app when it is there, and the website when not. It needs two numbers in Settings (see [app-stores.md](app-stores.md)).
- Lists draw only what is on the screen, photos come in the right size, and the server puts homes on the map together.

## Checks

Each change to the app runs types, style and tests, then builds a real Android app and walks through it: search, filter, sign in, book, my visits. On a public repository it also builds and opens the iPhone app.

## Not in the app

- Packages, credits and adverts are bought on the website. Apple and Google take a share of what is sold inside an app.
- Adding and editing homes, and running an open home, open the website.
- Joining opens the website.
