# Sprint 2: Accounts

| Part | Done when | Proof |
|---|---|---|
| 2a Join, sign in, codes | A new member joins on a phone without help | `JoinTest`, `SignInTest` |
| 2b Roles and Login As | Switching changes the menu and data at once, with a clear label | `RolesTest` |
| 2c ABN and licence checks | Someone who is not approved cannot publish, invite or withdraw | `ChecksTest`. The `approved` rule guards inviting now; publishing and withdrawing use it when they are built |
| 2d Permissions and history | No role can open another account's records | `TeamTest`, `RolesTest`, `ChecksTest` |

## How signing in works

- A passkey (face or fingerprint) is enough by itself. The device checks the person.
- Otherwise a code by email, a code by text, or a password. Agencies, agents, staff, groups and SRE need two different ones.
- Codes last 10 minutes, work once and allow 5 tries. Only a hash is kept.
- The page never says whether an email has an account. The email itself does.
- Until an email service is on, joining is closed and SRE staff sign in with a password alone. Switch Brevo on first.
- Passkeys belong to the address in `APP_URL`. Changing the address later means everyone sets them up again.

## Rules for later modules

- `role:agent,agency` who may open a page. `can-do:listings` what the agency lets a person do. `approved` for anything that publishes, invites or withdraws. `recent` for sensitive changes. `staff:people` for one part of Admin.
- Always find records through the agency or person in `CurrentRole`, never by number alone.
- Send email and text only through `Messages\Contracts\Messenger`.

## Files

Licence, group and ID files are encrypted, opened only by the owner and the approver, and every opening by an approver is recorded. ID files are deleted 30 days after the decision. They stay on the server's disk until Cloudflare R2 is connected in sprint 3.
