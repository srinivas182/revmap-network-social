# Sprint 33: Share and network

## What the leaders do, checked on 26 December 2026

| Who | What they do | Where it falls short |
|---|---|---|
| realestate.com.au, Domain | We found no way for members to invite people or to see what a share brought | A share disappears: nobody is thanked |
| Finder, PropertyMe, Frasers Property | One personal link and a gift card | A list at most. No posts for each kind of person, no chat |
| eXp Realty (My eXp) | Network by level, new people, a goal | For agents only, and built around recruiting |

## What we built

- 50 posts to invite people, ten for each role, in three shapes, with the member's own link. The words never promise money.
- Who joined: numbers, weeks, roles, time, search, download, and a chat sign.
- Network tree: five levels, opens step by step. Rows on a phone.
- Top sharers: for a home, a suburb, an agency and HQ.
- Homes to share can be filtered by reason and suburb.
- The AI credits strip is there for every role, also before the key is connected.

## Rules

- A member sees a first name and one letter. People who work in public have their whole name.
- The page to join says who invited you and what they will see.
- Only someone you brought, or who brought you, can get a message from the network. One message until they answer. A block stops everything.
- Looking up or sideways in the tree is not possible.
- Switches: `sharing.invites`, `sharing.top`, `module.network`. On a test server a new switch opens by itself, unless somebody touched it.

## Open

- The lawyer reads the 50 posts and the network pages. Australia bans schemes that pay mainly for recruiting.
