# Sprint 41: security, the last sprint

Owner: "security cannot be compromised ... precautions taken to block phishing, brute attacks, SQL injection and all type of cyber attacks".

## What we built
1. **A stolen CRM login cannot empty an agency.** When a CRM takes more than 5 homes and more than 25% of an agency off the site in one day, or cuts prices by more than half, those changes wait. The agency gets an email and an alert, sees the list, and says yes or no. Both numbers are in Settings.
2. **FTP from a new place** is told to the agency, at most once a day.
3. **Emergency stop:** five buttons in Security watch.
4. **Emails in our name:** Security watch reads SPF, DKIM and DMARC of the sender.
5. **Known faults in parts:** looked for each night, on the server and at GitHub.
6. **Harmful words in every form:** a test types 13 kinds of attack in every address of the site. For each change as a guest, an agency and HQ; each night as all ten roles.
7. **Clean input:** broken letters, zero bytes and lists where a word belongs are taken out before any page reads them.
8. Answers for programs never show the names of our own parts. Extra lines keep other websites out. Sessions are encrypted by default.
9. `/.well-known/security.txt`.

## What the new test found, and is repaired
Seven public addresses and two for members fell over with an error page when somebody sent broken letters or a list in the address: assistant agents (site and app), prices, waiting, agents, calculators, homes of the app, saved replies, and removing a passkey. Nobody could read or change anything with it.

## Not built
- A command that encrypts everything again after a change of `APP_KEY`.
- The outside test. See `security.md`, part 10.
