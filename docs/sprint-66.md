# Sprint 66: folders to share, bank details in the profile, news for pilot agencies

Points of the team on 29 December: Pooja 8 to 11, Neha F-05, Sudhir 1.

## What the others do

| | Folders for homes | Notes | Documents | Rights for each person | End of access |
|---|---|---|---|---|---|
| realestate.com.au | Collections, shared by a link | One for each home | No | No | No |
| Domain | Shortlists, shared with one partner | One for each home | No | No | No |
| Zillow | Saved homes with one co-shopper | Yes | No | No | No |
| Homely | One list | Yes | No | No | No |
| SRE | Any number of folders | For the folder and for each home | Yes, locked | View, add or manage | Now, on a day, or for one person |

These are the public pages of each site, as we know them. A site can have changed since.

## What we built

- **Saved** is one short page: folders, all homes and searches have a tab each. Each folder is one card with its photos, who sees it, and one press to notes, documents and people.
- **A folder** has a page with four tabs: homes, notes, documents and people.
- **Rights**: view only, view and add, or manage. Only the owner can let someone manage, close the folder or remove it.
- **Invitations** go to one email, work once, and end after 14 days. Someone else who opens the link does not get in. Take one back at any time.
- **Close a folder** now or on a day. Nobody is removed, so one press opens it again. One person can have an end of their own.
- **Documents** are locked on the disk, up to 10 MB, PDF or photo. New ones are private: you, and who manages the folder, until you share them. They go with the folder, and with the account.
- **Bank and tax details** stand in the profile of every role, before the first reward. Nothing but the last digits shows there.
- **Pilot**: when SRE adds an agency, everyone who works there gets an alert and an email, and finds the pilot page on the dashboard until the agency says yes.

## Safe

- A name in an invitation cannot hold a link, and a folder name with a link is left out of the email.
- Invitations need the email switch, and there is a limit for each hour.
- Fresh start and erasing an account also remove notes, documents and invitations.

## Tests

`FoldersTest` (4), `SearchTest`, `LaunchTest`, `ProfileTest`, `FreshStartTest`.
