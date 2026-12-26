# Sprint 36: Workflows

## What the leaders do, checked on 26 December 2026

| Who | What they do | Where it falls short |
|---|---|---|
| Follow Up Boss | Action Plans that follow up on leads, on every plan | Only for agents, paid for each user, and only about leads |
| BoldTrail (kvCORE) | Automation inside a large CRM | The same, for a whole office |
| HubSpot | Workflows, and an assistant that builds one from words | In the editor the assistant changes the steps, but not what starts it |
| Zapier | Copilot makes a draft from plain words | A person must check it, and each step counts against the plan |

## What we built

- `/workflows` for every role, HQ included. What starts it, conditions, and up to 12 steps.
- 33 things that can start one, plus two by the clock. Each person sees only what their role gets news about.
- Steps: tell, task, answer, email of HQ, wait, go on only if nobody looked.
- Plain words become a workflow with AI. Without AI, the ready ones that fit are found.
- 17 ready ones. "In one sentence" says what a workflow does. "Look back 30 days" shows how often it would have started.
- History of each run, with what it did and why it stopped. Time saved is an estimate: 1 to 3 minutes for each thing.

## Rules

- One seam: `alert.told`. Every piece of news under the bell passes it once, for the person it is for. So a workflow can never see more than its owner.
- What a workflow does starts no other workflow (`Context workflow`).
- An owner of an agency may watch the team. Rewards, ideas and chats of others stay private.
- An automatic answer: in the name of the agent, marked, once a day in a chat, never after a real answer, and the person still counts as waiting.
- 200 runs in 24 hours switch a workflow off. At most 25 for each person and role.
- When someone leaves, what waited stops.
- Switch: `module.workflows`.

## Also in this release, reported while testing

- Ask SRE: smaller text, answers of about 60 words, steps in the right order, no list of links, questions to ask next.
- The map stayed empty when no home fitted. It shows Australia now, and the page offers which filter to take off.
- The Emails page broke after an own email was sent.
