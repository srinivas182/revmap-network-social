# Sprint 26: Scale

## 26a Scale test
- `platform:load-make` fills a separate database with invented homes. 5 million took 8 minutes.
- `platform:load-test` times search, maps and feeds. `deploy/visitors.mjs` sends many people at once.
- Measured on a small computer (2 processors, 8 GB) with 5 million homes. What was too slow, and what changed it:

| What | Before | After |
|---|---|---|
| Map of a whole state | 47 s | 0.3 s |
| Suburb page, 200 people | 1.5 s | 0.13 s |
| Last change of 1,000 agencies can be found | 337 s | 94 s |
| Work of the server for one search page | 114 ms | 58 ms |
| People at once before pages get slow | under 200 | 400 |

- How: one index that holds almost every filter; one number for all features; cards read last; the search page counts once; switches read once for each page; the line to the database stays open; what follows from a change has its own queue, the search first.
- 400 people at once, each opening a page every 20 seconds: 20 pages a second, none failed, 95 of 100 under half a second. The map missed its own target of 0.3 seconds then (0.48).
- **Not done:** 25,000 people at once, and a full day. This needs the real servers.

## 26b Recovery
- A backup every 10 minutes, not once a night. Old ones thin out to one a day.
- Photos and private files are copied to a second place. Before this sprint they were in no backup at all.
- `platform:restore` builds everything from one file. The check of every change now throws a server away and makes a new one.
- 5 million homes came back in 4 minutes. A second database took over in under a second, and 471 of 471 saves were there.
- **Not done:** the same with a real second provider.

## 26c Our own security review
- `tests/Feature/DoorsTest.php` reads every address of the site. A page is public only when it is on a written list, every HQ page asks for the SRE team, everything has a limit, and changes come only from our own pages.
- Every page and button now has a limit for each person. Before, 199 buttons for signed-in people had none.
- Sign-in cookies travel only over https in production, and what we remember about a visit is encrypted.
- The server image refuses to build with a PHP that has the PHP2Shell hole (before 8.4.28).
- No known problems in the packages we use.
- **Not done:** the test by an outside company. It is still needed.

## 26d Regions
- HQ opens SRE region by region. Ten steps count themselves, eight are ticked by a person, and each agency shows how far it is: joined, CRM, first home, first lead.
- Opening with needed steps still open asks for a reason, and keeps it.
