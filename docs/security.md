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
