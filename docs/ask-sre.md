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

## In the back office it also does things
Every signed-in role, from every page of the back office. On the public site it only answers.

- **Look**: tasks, leads, inspections, own homes, messages, wallet, workflows, numbers, what waits, any page of the menu; for HQ what waits for a decision.
- **Do**: make, finish or move a task, also for a colleague; write a note on a lead, move, remind, answer or give it to a colleague; add an open home; build a workflow and switch it on or off.
- Before anything changes it shows line by line what will happen. The person presses one button, or "No, do nothing". A button works once, for 15 minutes, for that person in that role only. The rights are checked again at the press.
- When a word is missing it asks for it, and takes the next words as the answer. When two people fit a name, it shows both.
- It never deletes or cancels, never pays, and never publishes a home. It says so and names the page.
- Plain rules understand the common words, free and without AI. Only when they do not, AI chooses which skill fits (`Task::Act`, paid by SRE). It gets what the person typed, the date and the list of skills, and nothing from our records. The code then finds the lead or the task.
- HQ sees on "What people ask" only which kind of thing was asked, never the names or notes.
- A module adds its own skills with `ProvidesSkills` and `Module::skills()`. The assistant has no list of them.

## Speaking (`assistant.voice`, Off at first)
- A microphone stands beside Send, in the back office and on the public site. One tap, and it listens (Srini, 26 December). The line under the box says where the sound goes, before and while someone speaks.
- The browser records at most 30 seconds, and stops by itself after a pause. The sound goes through our server to OpenAI, which gives the words back. We keep neither the sound nor who spoke, only how many seconds a day.
- The words come into the box. The person reads and changes them, then sends them. From there everything is the same as typing, so a button still stands before every change.
- Hints for the hearing are real estate words and the suburbs where we have homes. Never the name of a person.
- The microphone goes away without a key, with the switch off, and at US$20 a month. Each person: 8 a minute, 150 a day; a visitor 30 a day. All but the counts are settings.
- "Use the Australian address" needs an OpenAI project made for Australia. OpenAI then stores there, and may still work on the sound elsewhere. The privacy policy says so; the lawyer reads it before the switch opens.
- Only on the website, not in the phone app yet.
- Not tried: a real OpenAI key, and Safari on a real iPhone.
