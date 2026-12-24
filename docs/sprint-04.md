# Sprint 4: CRM connection

| Part | Done when | Proof |
|---|---|---|
| 4a Connect steps | An agency connects without a developer, in under 10 minutes | `CrmConnectionTest`, and a browser walk on phone and desktop. The time Eagle or another CRM company takes is not in our hands |
| 4b Questions | No technical error is shown to an agency | `CrmConnectionTest` |
| 4c Health and compare | SRE knows about a stopped feed first | `CrmConnectionTest`. The compare is tested with made-up Eagle answers, not the real Eagle |
| 4d Other CRMs | Each CRM passes the same files as Eagle | `CrmConnectionTest`, with sample files. Real files from each CRM are still needed |

## Switches, all Off at the start

- **Agencies connect their CRM** shows the page.
- One switch for each CRM. Turn it on when that company has added Social Real Estate. Agencies that pressed Tell me get one email.

## How each CRM is connected

| CRM | Who acts | Source |
|---|---|---|
| Eagle | The agency, in Portal Pushing | Eagle help |
| VaultRE | The agency writes to VaultRE support; we give the words | The way another portal explains it |
| Rex | SRE asks Rex, because Rex takes the request only from the portal. Press "Rex has added them" when done | Rex help |
| Reapit Sales | The agency, in My Office, Edit Details, Portal Exports. Reapit must know us first | Reapit help |
| Other | The CRM's support team, with the code and private link | |

## Rules

- We give each agency a code. An agency can never type a code, so it cannot take another agency's homes.
- A private link proves who sent the file. Any code in it is accepted, unless it belongs to another agency.
- An unknown status keeps a new home as a draft until someone answers.
- An answer fixes the homes it is about and is used from then on.
- Moving to another CRM is done by SRE, because each CRM numbers homes differently and every home would come twice.
- "Quiet" is judged by each agency's own rhythm: 3 times its usual longest wait, between 2 and 10 days. New agencies get 4 days.
- The compare reports. It never removes a home. If Eagle's numbers differ from those in its files, it says so and raises no alarm.

## Different from the plan

The plan asked for a check of the CRM every 15 minutes. Eagle's published Partner API has no "changed since" question, so we compare in full each night, and on Check now. The 15-minute job watches our own side: stopped, stuck or failing feeds.

## Before going live

1. Real files from each CRM, and MRI's agreement.
2. An FTP address for CRMs that push by FTP. It is made with the server; files land in `FEEDS_FOLDER`.
3. Set "Send feed warnings to" in Settings.
