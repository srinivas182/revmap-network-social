# Sprint 34: Tasks

## What the leaders do, checked on 26 December 2026

| Who | What they do | Where it falls short |
|---|---|---|
| Rex CRM | Reminders and tracks, for one person or a group, repeated steps, moving tasks when someone leaves | Built for the office. We found no task that a seller or buyer can answer |
| Agentbox, VaultRE | Task lists and plans inside the CRM | The same |
| realestate.com.au, Domain | We found no shared tasks between agent and seller | Everything goes by phone and email |

## What we built

- My tasks for every role: late, today, coming, without a day. List and week.
- One line is enough: "Call Mia tomorrow 3pm". No AI and no credit needed.
- Agency to team, agent to own sellers and buyers, HQ to HQ staff. Never to a stranger.
- Done or Ask in one press. The giver hears it.
- Steps, 11 ready lists by role, AI that writes the steps, repeats.
- Team view: who has what, late ones in red.
- The number in the menu, the first page, My helper, and one email at 7:30 in the morning.
- "Make a task of it" on a lead.
- When someone leaves the agency, open team tasks go to the next person.

## Rules

- Someone who got a task can finish, move and ask. Only the giver changes or removes it.
- A seller or buyer never sees the office page behind a task.
- An agency owner does not see what an agent agreed with a buyer.
- Switch: `module.tasks`. Other modules give tasks through `Tasks\Contracts\TaskBook`.
