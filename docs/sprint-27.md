# Sprint 27: From idea to fix

Two switches, both Off at first: **Ideas and issues** and **Watchover** (which needs the first one, at least for the SRE team).

## How something goes from told to thanked
1. A member tells us, or our monitor finds a fault. Both come in one list.
2. A person at SRE gives a **score**. It sorts the list, and says why. Issues: critical 90, high 65, medium 40, low 15, and 2 for each other person who told us, 10 at most. Ideas: how many asked (40), how much it helps (40), how little work it is (20). We guess the first one, with a reason.
3. **Work pack**: a file with the chosen things. Names, emails, phone numbers, addresses and keys are taken out. A person reads it once before it is made. Pictures only go along when that person ticks them. The words of members are marked as data, never as instructions.
4. Whoever fixes it adds `web/fixes/<number>.json` to the change (see `web/fixes/README.md` and the file inside each pack).
5. After the deploy the platform finds that file, opens the page every ten minutes and looks for the words, and watches for the fault. **After 24 hours without trouble, people are thanked by themselves**: credits, email, pop-up. Nobody closes anything.
6. When it comes back, it opens again under Building and To decide, and nobody is thanked too early. A thank-you is never given twice.

The tests of a change run before it can go live. On the live site only the page check and the monitor run, because a live server has no test tools.

## Credits
Critical 50, high 50, medium 25, low 10, and at most 150 for one person in a month. All are settings. Faults that the monitor finds earn nobody credits.

## Small changes and careful ones
`deploy/gate.mjs` reads what changed. Only words, colours and layout on ordinary pages are small. Money, sign-in, rights, personal data, prices, links, new files and the rules themselves wait for a person. When it is not sure, a person looks.
A small change goes live by itself only when the repository variable `SMALL_FIXES_GO_ALONE` is `yes`, the branch is `fix/idea-…`, and both big checks are green. It is not set.

## Watchover
Errors on the server, failed work, pages that are slow often, and faults in browsers and the phone app. The same fault is one line, with the times and the days. No personal details are kept: the values in a database error, what stands after a question mark in an address and the number of a home are left out. Anyone can send a fault from a browser, so it comes on the list only after 3 people had it.

**Laravel Nightwatch** can watch the server from outside too. It is a paid service, so it is off until a key is set: `NIGHTWATCH_ENABLED`, `NIGHTWATCH_TOKEN` and `docker compose --profile nightwatch up -d`. It gets the number of a person, never the name or email.

## Also
- The same thing told twice is found by the words of the title, then by AI. A person decides, can take them apart again, and the second person gets a kind email.
- A summary by email for the people HQ chose: every day, every second day or every week. Security is only a number in it. The button opens the work pack, which needs a sign-in.

## Not tried
A real Nightwatch account, a real deploy that closes an idea, a fix made from a real pack, and a real fault on a real phone.
