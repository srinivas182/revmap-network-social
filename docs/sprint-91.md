# Sprint 91: leads as on the old site

| Who | What Hitesh saw | What it is now |
|---|---|---|
| Member | Agents and agencies in one list, two people with one name | Only agents, with member code and agency |
| Member | "What they look for" with ten questions | Agent, property, first name, surname, mobile, email, notes, consent. Close, Save, Submit |
| Member | A plain box for the code | Six boxes, and "Send again" after 60 seconds |
| Member | No way to send a seller to an agent who is not here | "Invite them": name, mobile, email. One email, without the name of the seller |
| Member | One menu line | Buyer, Seller, Investor and Tenant leads, each with status, search and Excel |
| Agent | Stage and hot or cold | Only Accept and Reject. The lead shows when the time ends |
| Agent | A percentage typed for each lead | One "Seller lead value" for all, never under what SRE set |
| HQ | "Ask Noah", and "Give it to an agent" beside it | "Submit to Agent". Another agent only when there is none, or one said no |
| HQ | Search only | Filters: day from and to, member, agent, submitted or not, status, step. Excel |
| HQ | One percentage for everybody | The lowest for each agent (usual 0.15%), and the agent can go higher |
| Agency | A menu Refer someone | None |

## Rules

- An agent has 3 days (`referrals.days`). `referrals:expire` runs each hour, and a late yes is refused at once.
- A no and no answer are kept in `referral_answers`. The lead goes back to SRE, and the agent sees it as Rejected or Expired without a name.
- The percentage of the agent is copied to the lead at the yes. A later change does not touch it.
- An invited agent is matched by email after they join.
- Deal codes: BUY, TEN, SELL or INV, the year and the number.

## Leaders

Rex and VaultRE keep referrals inside one agency. OpenAgent and LocalAgentFinder send sellers to agents for a much larger part of the commission, and the person who knows the seller gets nothing. None of them checks that the person agreed.
