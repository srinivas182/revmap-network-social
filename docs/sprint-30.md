# Sprint 30: Security

Switches, all Off at first: **Authenticator app and backup codes** (`access.authenticator`), **Trust this device** (`access.trust`), **Was this you?** (`access.was-this-you`), **Refuse leaked passwords** (`access.leaked-passwords`), **Slow down machines that guess** (`access.puzzle`), **Security watch** (`module.shield`) and **Virus check on every file** (`shield.files`).

## Always on, no switch
- **One account has one limit, from every address together** (20 wrong tries in an hour). Until now someone with many addresses had more tries. A device that the person used before has a limit of its own, so strangers cannot lock anyone out.
- **A text never counts as the second step** for the SRE team, agencies, agents, property managers, buyers agents and groups.
- **Mended: "Keep me signed in" counted as proof.** After a session ended, that cookie opened bank details for 30 minutes without a question. Now it asks.
- **Mended: an agent with only a face or fingerprint could get in with an email code alone.** Now the face or fingerprint is the second step.
- Before money, bank details and access, those people prove it with a face, a fingerprint, their app or their password. An email code is not enough.
- An email goes out when a password, a face or fingerprint, an app or backup codes are added.

## Authenticator app and backup codes
A QR code, six numbers, done. A code works once. Ten backup codes are shown once; we keep only their fingerprints, and an email tells when one is used. With this switch on, the SRE team must have a face, a fingerprint or an app (setting `access.team-strong`).

## Trust this device
After both steps, the second is skipped on that device for 30 days. Never for money, bank details or access. A new password, "Sign out" of that device and "Not me" end it.

## Was this you?
A sign-in from a new device sends an email with one button. The page asks Yes or No, because mail programs open links by themselves. **No** signs out every device, takes away the password and whatever was added since, and locks the account. Only a code by email opens it. The button works for 7 days.

## Test code 123456
`SRE_TEST_CODE` and `SRE_TEST_ACCOUNTS`, in the settings of a test server. It stands for a code by email or text, never for a password or an app. A live server does not start with it: a test and the deploy proof both show that.

## Passwords
Refused when easy to guess, or on the public list of stolen ones (Have I Been Pwned). Five letters of its fingerprint leave our server. When that list does not answer, the password is accepted.

## Files
Each file goes through ClamAV on our own server before any page sees it. No answer means no file. Files from a CRM are text that we only read. Limit of the check: 25 MB for one file; a bigger one is refused while it is on, except data files that HQ loads.

## Small sum
After 3 wrong tries the browser, or the app, solves a sum of about a second before each new try. It does not prove that someone is a person; it makes a million tries expensive. Nothing comes from another company.

## Security watch (HQ)
- Looks every minute: one account tried from many places, one address that tries many accounts, far more than usual, "Not me", a virus, a virus check that does not answer.
- An address that tries 10 accounts in 10 minutes cannot sign in for an hour. Known devices there still can.
- **Practise an attack** writes a made-up attack, and the clock must find it. In the test the alert came after 1 minute.
- What protects us, who in the team is weak, and which key is too old.
- The log holds network addresses for 90 days, and no emails.
- **Data breach plan**: 12 steps, four people, a clock of 30 days. A lawyer reads it before launch.

## Needs the real servers
Cloudflare, closed database, secrets and changing keys: [security.md](security.md), with `deploy/check-closed.sh` to prove it from outside.

## Not tried
Real authenticator apps on a real phone (the codes follow the published examples), the real list of leaked passwords, a real attack, Cloudflare, and an outside security test.
