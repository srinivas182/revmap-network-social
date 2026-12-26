# Security of the live server

Do this once the real servers are there, before the first member joins. Then run `deploy/check-closed.sh <server> <site>` from another computer, and book the outside security test.

## 1. Cloudflare in front
1. Move the domain to Cloudflare, with the orange cloud on for the site.
2. SSL: **Full (strict)**, with an origin certificate on the server. Always use HTTPS: on.
3. Firewall of the server: ports 80 and 443 only from the addresses on cloudflare.com/ips. Nothing else from outside.
4. `TRUSTED_PROXIES`: the same addresses, or the address of the load balancer. Without it every visitor seems to come from Cloudflare, and the limits count them as one person.
5. Rules: managed rules on. Bot fight mode off for `/feeds/*`, `/stripe/news`, `/hooks/*` and `/api/*`, because CRMs, Stripe and the app are machines.
6. Never cache a page with a session. Cache only `/build/*`, `/media/*` and `/brand/*`.
7. In Admin, Security watch: switch on **Cloudflare stands in front of the site**. From then on we see new countries.

## 2. Database and Valkey closed
- A private network. Only the app servers may connect. No public address.
- The app has its own user that owns only its database. People use another user, with their own name.
- Valkey needs a password and TLS.

## 3. SSH
- Keys only, no passwords, no root. Only from the addresses of the team, or through a VPN.

## 4. Secrets out of files
- Keep them in the secret store of the hosting (for DigitalOcean App Platform: encrypted variables). On a plain server: one file, `/srv/sre/.env`, mode 600, owned by `deploy`, and never in a backup of the server.
- Keys of outside services (Stripe, Brevo, Twilio) are not in this file. They are typed in Admin, Integrations, and kept encrypted.
- A copy of `APP_KEY` and `BACKUP_KEY` in the password manager of two people.

## 5. Change keys on time
Admin, Security watch says when a key is older than 180 days.

| Key | How | What people notice |
|---|---|---|
| Stripe, Brevo, Twilio, maps, AI | Make a new one there, type it in Integrations, press Test, switch on, then delete the old one there | Nothing |
| Database, Valkey | Make a second user, change the settings, deploy, delete the first | Valkey: everyone signs in again |
| `REVERB_APP_KEY`, `REVERB_APP_SECRET` | New ones, deploy | Nothing |
| `BACKUP_KEY` | New one, deploy, make a backup and test it. **Keep the old one for as long as old backups are kept** | Nothing |
| `APP_KEY` | See below | Everyone signs in again |

**`APP_KEY`.** Bank details, ID papers, authenticator apps and saved service keys are encrypted with it.
1. The first time only: set `PASSKEYS_USER_HANDLE_SECRET` to the key of today. Without this, every face and fingerprint stops working.
2. Put the key of today in `APP_PREVIOUS_KEYS`, and a new one in `APP_KEY`. Deploy.
3. Old details still open with the old key; new ones use the new key. The old key must stay in `APP_PREVIOUS_KEYS`. A command that encrypts everything again, so the old key can go, is not built yet.

If a key may be known to a stranger, do not wait: change it the same hour, as in the data breach plan.

## 6. Virus check
`docker compose --profile virus up -d`, wait two minutes, `php artisan shield:try-files`. Then switch on **Virus check on every file**. It needs 2 GB of memory. While it does not answer, no file is accepted, and the team gets an alert.

## 7. When personal details get out
Admin, Security watch, Data breach plan. Print it, with the four names and phone numbers.

## 8. What attackers try, and what stops it

No website is 100% safe. The aim is that each attack meets more than one wall, that we see it within minutes, and that one press stops it.

| Attack | What stops it | How we know |
|---|---|---|
| False emails and look-alike pages (phishing) | SPF, DKIM and DMARC on our domain. Face or fingerprint sign-in, which does not work on a copy of our site. "Was this you?" for a new device. Messages warn about payment tricks | Security watch reads the three lines of the domain every 6 hours |
| Guessing passwords | Limits for each account, each address and each form; a puzzle after wrong tries; leaked passwords are refused; the team needs a second proof | Alarm after many wrong tries |
| Harmful database words (SQL injection) | Words of people never stand inside a question to the database | `SafeCodeTest` reads every file. `NastyInputTest` types them in every form of the site |
| Harmful script (XSS) | Words are drawn as words; the browser runs only our own scripts (CSP) | The same two tests |
| Forms sent from another website (CSRF) | Each form carries a secret; cookies stay on our site; `Cross-Origin-*` lines | `DoorsTest` holds the short list of addresses without the secret |
| Harmful files | Type and size are read from the file itself; pictures are drawn again; virus check; private files need a signed link | Alarm when the virus check does not answer |
| Harmful XML from a CRM | No outside parts are loaded, and only known fields are read | `FeedsTest` |
| A stolen FTP or CRM login | It opens one folder, for writing only. Homes come in under the agency of that login. More than a few homes that leave the site at once wait for a yes. A login from a new place is told to the agency | `CautionTest` |
| Too much traffic (DDoS) | Cloudflare, limits for each person, address and form | Alarm on sudden traffic |
| A stolen account of a member | A fresh sign-in before bank details, keys or money; the new bank account waits; a second person agrees on payments | History of every change |
| A known fault in a part we use | `php artisan shield:parts` each night on the server, and `nightly-security.yml` at GitHub | Alarm in Security watch, and an email of GitHub |
| Stolen server or backup | Bank details, papers and keys are encrypted; sessions too; `APP_KEY` is not in the backup | - |

**Emergency stop** (Admin, Security watch): new members, messages, payouts, files, or CRMs and machines. People can still look at the site.

**Someone finds a hole:** `/.well-known/security.txt` says where to write.

## 9. The three lines that stop emails in our name
At the company where the domain is kept. Brevo shows the exact words of the first two under Senders, Domains.
1. SPF and DKIM: as Brevo shows them.
2. `_dmarc`, type TXT: `v=DMARC1; p=none; rua=mailto:<your mailbox>`. Watch the reports for two weeks, so no real mail is lost.
3. Then change `p=none` to `p=quarantine`, and later to `p=reject`.

## 10. The outside test
A company that is not MCS does this on stage, before the first real member. Ask for a web, API and phone app test after OWASP ASVS level 2, with a second look after the repairs.

Give them: the address of stage, two people of each role in two agencies, one FTP login, this page. Ask them to try above all:
- one agency reading or changing homes, leads, contacts or messages of another;
- a member reaching the back office;
- changing where money goes, and paying twice;
- everything that a stolen FTP login can do;
- links with a token: offers, visits, reviews, references, private files;
- the assistant: making it say or do what the person may not.
