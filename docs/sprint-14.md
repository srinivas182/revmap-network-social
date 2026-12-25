# Sprint 14: Launch

The last sprint. What needs no outside account is built. What does is on one page in HQ, with a name beside it.

## HQ, Launch
- **Ready?** 34 lines. We count what we can see ourselves: keys, backups, load tests, protections, CRM, moved data, pilot. A person ticks the rest, and we keep who and when. One press copies the open list for Wes, the lawyer, the accountant or our team.
- **Switches.** All switches stand in six waves. A wave opens with one press, first for the pilot, then for everyone, and closes with one press. Opening early asks for a reason. What needs a lawyer or another company has no such button. A test fails when a new switch is in no wave.
- **Old site.** Practise, practise again, move. Counts, reasons and samples beside each other.
- **Pilot.** How far each agency is, a face for each day, what they say, and our answer.

## Moving the old data
`php artisan platform:move`. Tried on the real structure of the old database (271 tables) with made-up rows: 9 people and 382 homes in 5 seconds. A practice runs everything in one transaction and takes it back. The old database refuses to be changed. Steps: [launch.md](launch.md).

## Old links
Switch **Old links work** (`launch.old-links`). A link of a home, an agent, an agency or a member leads to the right page, with code 301 so that search engines follow. A home that did not come leads to its suburb. Only looked up when our own site does not know the address, or when an old address looks like ours.

## Pilot
New: until now nobody could be made a pilot agency. Whoever joins a pilot agency joins the pilot, and whoever leaves it leaves.

## Numbers chosen by Claude, changeable in Modules
One pilot agency must say yes, after 14 days. 1,000 people at once in the load test.

## Not done, because it needs real servers or people
- Moving the real rows. We have the structure of the old database, not what is in it.
- Load test on the real servers. Payments were not load tested at all.
- The outside security test.
- A real pilot.
