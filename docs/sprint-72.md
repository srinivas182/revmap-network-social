# Sprint 72: documents of a home

- On the page of a listing, and in the Photos step of Add listing: contract, price statement, rental appraisal, building and pest report, other. PDF or photo, up to 15 MB, 20 for each home. Kept encrypted.
- For each document the agent chooses one or both: **Everyone can open it**, and **Send it to people who ask**. With none it is private.
- A member who asks gets **one folder of that home** in Saved, with the documents that are sent, and an email. Asking again adds only what is new. The agent gets an enquiry with their name.
- A guest reads what they agree to, scans the QR code or goes on, joins or signs in, and then finds the folder. Opening a link never gives a name away.
- Whoever deletes that folder is **Not interested**: the day stands on the enquiry, it moves to "Not going ahead", and the agent hears it.
- An old address of a home keeps what stands behind the question mark when it goes to the right one.

## Database

Adds only: `home_papers`, `home_paper_asks`, `saved_folders.home_id`, `saved_folder_files.source`.

## Switch

`module.papers`, off until HQ opens it. On a test server it is open.

## Tests

`PapersTest` (5).
