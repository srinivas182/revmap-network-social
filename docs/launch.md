# Opening day

HQ, **Launch** shows what must still be done, who has it, and copies the list for each person. This page is the order for our team.

## Six weeks before
1. Real servers: [setup.md](setup.md), then [security.md](security.md). Test server first, then the live one.
   On the live server also run `bash /srv/sre/deploy/ftp-on.sh ftp.socialrealestate.ai` as root (Srini, 26 December: FTP is on from the first day). How it is kept safe: [crm-in-the-back-office.md](crm-in-the-back-office.md).
2. Integrations in Admin: Brevo, Stripe with test keys, ABN Lookup, Cloudflare R2, a map, Anthropic. Press Test on each.
3. Launch, Switches: **Safety first** for everyone.
4. Book the outside security test.
5. Load test on the real servers: [recovery.md](recovery.md), Speed. 1,000 people at once is the goal for one region; HQ can change it.

## Four weeks before: move the old data
The old database is only read. Make a user that may do nothing else:

```sql
CREATE USER 'sre_look'@'%' IDENTIFIED BY '...';
GRANT SELECT ON old_database.* TO 'sre_look'@'%';
```

Work on a copy of the old database when you can. Set `OLD_DB_HOST`, `OLD_DB_PORT`, `OLD_DB_DATABASE`, `OLD_DB_USERNAME`, `OLD_DB_PASSWORD`, and `OLD_FILES_URL` (where the photos of the old site are). Then:

```bash
php artisan platform:move          # a practice: does everything, then takes it back
php artisan platform:move          # once more, on another day
php artisan platform:move --real   # keeps it. Refuses without two good practices
```

- It may run again: what is here already stays as it is. New people and homes since the last time come along.
- **What comes:** people with name, email and who introduced them; agencies with name and ABN; homes with photos; every old link.
- **What does not:** passwords, bank and tax details, wallets, messages, leads, keys. A wallet with money in it is named in the report: settle it by hand.
- Approvals do not come. Everyone with a licence sends it again.
- Homes for sale come as drafts. When the CRM of the agency sends the same home, the CRM takes it over. Sold and let homes come only when SRE had approved them.
- Take the `OLD_DB_` settings away after the last run.

## Two weeks before: the pilot
1. The first agency joins like anyone else, and we approve it.
2. Launch, Pilot, Add an agency. Everyone who works there is in, also who joins later.
3. Launch, Switches: **Agencies and buyers**, For the pilot. Visitors see nothing yet.
4. One hour with them: [training.md](training.md).
5. Each day from 3 pm they are asked how it went. Each weekday at 8.15 the team gets a summary. Answer every bad day the same morning.
6. The owner presses **Yes, go live**.

## Clear the test people and homes

`php artisan platform:fresh-start` takes away all people, homes, leads, visits, messages, adverts, bills and rewards. Every switch, setting, key, package, price, rule and page stays, and so does the SRE team. It makes a backup first and asks for three words. To take the set-up of the test server to the live server: make a backup there, restore it on the live server ([recovery.md](recovery.md)), then run this command.

Before opening, HQ types the name of the lawyer in the settings where the test site wrote its own words, and looks at the prices and reward percentages, because the sample ones are made up. The Launch page shows what is left. `SRE_TEST_CODE` never comes along: a live server does not start with it.

## The day
1. Launch says **Ready to open**.
2. 6 am: `platform:move --real` once more. Wes looks at ten homes.
3. Point the address at Cloudflare. Run `deploy/check-closed.sh`.
4. Stripe: live keys.
5. Launch, Switches: **Agencies and buyers**, For everyone.
6. Open the front page, search, one home, join and pay as a stranger, on a phone.
7. Launch, Old site: tell the members.
8. Turn the old website off, with one encrypted copy. It has open doors to personal details.
9. Watch Platform health, Watchover and Security watch until 9 pm.

## When something is wrong
- One part: Admin, Modules, switch it off.
- Everything new: Launch, Switches, **Close it**. Nothing is lost.
- A bad version: `deploy/deploy.sh --undo`.
- The server is gone: [recovery.md](recovery.md).
