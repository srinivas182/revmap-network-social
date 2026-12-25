# Ask SRE: answers, calls and leads

Three switches, all Off at first:

- `assistant.ask` **Ask SRE**: finds homes and answers from our own pages. Works without AI too.
- `assistant.anything` **Ask SRE answers any question**: with the Anthropic key it also gives general information.
- `assistant.calls` **Ask SRE books calls**: calls, the choice of an agent, and My assistant. Needs `leads.on`.

## How an answer is made

1. Hard stops first, in our own words: distress, the value of a home, earnings, the people of an area. AI never sees these.
2. Joining: our own words for each kind of person.
3. "I want to sell", "call me": a plain yes with a button.
4. What the agent answered before, for this home or page.
5. Ready answers from the modules: homes, this home, prices, help, their own jobs.
6. AI. It gets the pages we found, the last six turns, and who it talks with (a visitor, a member or someone in the trade). What comes from our pages names the page. What comes from general knowledge is marked, and the person reads "General information".

Tax, loans and law: general information only, with who may advise. Without AI the answer is the same short no as before.

A person never reads an AI answer with a link, a promise to act, an amount of money or a percentage that is not in our pages, a number beside a source that is not in that source, or no mark at all.

Emails, phone numbers and card numbers are taken out before anything is kept or sent to AI.

## Who gets the lead

| Where | Who |
|---|---|
| A question about a home | The agent of that home |
| On an agent's page | That agent |
| Selling, renting out or buying, after a personal link | The owner of the link, for 90 days |
| None of these | The visitor chooses one agent |
| Joining SRE | SRE, in the help desk |

- A chat is a number. It becomes a lead only when the visitor books a call and ticks the box. The exact words beside the box are kept.
- One person gets it. The address of the form decides who, and the visitor reads the name first.
- When the owner of the link is not an agent, an agent makes the call, because in most states only a licensed agent may do that work. The call counts for the owner of the link, who sees that it was booked and with whom, never by whom.
- Booked calls also count in the trail of shares, so rewards of Sprint 16 see them.

## Calls

- 30 minutes, the next seven days, at least one hour ahead, by the clock of the agent. Usual hours are Monday to Friday 9 to 6 and Saturday 9 to 1, until the agent changes them.
- Open homes, private visits and other calls are never offered. The database refuses two calls at the same time.
- No free time: the same form becomes a message to the same person.
- The visitor gets an email with a calendar entry and a page to cancel, and a reminder two hours before. The agent gets the lead at once, a reminder ten minutes before, and the call on Today.
- Calls to SRE are Monday to Friday 9 to 5, Melbourne time.

## My assistant

For every role: chats, answers, visits, calls and sales; where they came from; calls to make; questions only they can answer; their own link that opens the assistant.

Questions are kept 90 days, details of callers 24 months. Both are settings.

## Not tried

A real Anthropic key. Read a few answers under **What people ask, General** in the first weeks.
