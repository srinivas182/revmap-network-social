# Connect Soldly

An agency or an agent presses **Connect Soldly** under Integrations, signs in to Soldly and says yes. All their homes come as drafts and stay up to date. It costs nothing. Off until Admin adds the keys (Integrations, Soldly) and turns on **Connect Soldly with one button**.

The contract is the plan of 24 December 2026, "Soldly to socialrealestate.ai". This page says what we built from it.

## What we do

| When | What |
|---|---|
| Connecting | OAuth 2.0 with PKCE (S256). Only the browser that started can finish, in the same role, within 20 minutes. Both tokens are encrypted |
| First time, and Sync now | Every home with its status. Sync now at most every 5 minutes |
| Every 15 minutes | Only what changed. A marker older than 30 days means we read everything again |
| Soldly rings `/soldly/news` | We look at once. We check the signature and use each event once. We never read a home from the message itself |
| A home changes here | We tell Soldly: draft (with what is needed), live (with the link) or removed. Each change once |

A hidden price or street stays hidden. A private visit never shows. Private sellers' homes are left out. A home that is also in another CRM shows once.

## When something is wrong

| Soldly says | The agency sees |
|---|---|
| The hour is up | Nothing. We get a new token |
| connection_revoked, or the refresh token does not work | "Your Soldly connection has ended", Reconnect Soldly, and one email |
| agency_paused | "Soldly has paused this agency's account", Retry now. Homes stay |
| 429 | Nothing. We wait as long as it says |
| 5xx or no answer | "Retrying", with the next try after 1, 2, 4 and 8 minutes, then every 15. After 45 minutes: "We can't reach Soldly", one email, and SRE's team is told |

## What we need from Soldly (Sprint 63)

1. The token answer has `connection_id`, `type` (agency or agent) and `agency_name`.
2. Every webhook has `connection_id` at the top. Without it, news about a brand-new home waits for the 15-minute look.
3. `GET /listings` takes `status=all`.
4. `GET /agents` has each agent's `email`. We match people by it. Without it, the agency answers one question for each agent.
5. A refresh token that was used stays good for one minute more, with the same answer. Today a lost answer ends the whole connection, and the agency must connect again.
6. `who=agent`, `connection.revoked`, `connection.resync_requested`, the `draft` status and `POST /oauth/revoke`, as in the plan.

Give Soldly these addresses: `https://<our site>/crm/soldly/back` and `https://<our site>/soldly/news`.

## Not tried

The real Soldly. We tested against a stand-in written from Soldly's own code and the plan. Enquiries to Soldly (`POST /enquiries`) come with leads in Sprint 8.
