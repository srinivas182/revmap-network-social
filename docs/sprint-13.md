# Sprint 13: AI assistant

Off until Admin turns it on: **Ask SRE** (`assistant.ask`), **Call list** (`leads.calls`), **Numbers and posts for a home** (`listings.helper`). `assistant.tools` turns on everything that costs credits.

## Ask SRE

A button on every page. It finds homes, answers about the home on the screen, explains fees, answers from help pages, and tells agents who to call first.

How an answer is made:

1. **Limits first.** Tax, loans, law, what a home is worth, earnings, and the people of an area: fixed words from us, never from AI (`Limits`).
2. **Ready answers.** Each module answers from its own data with plain rules: search, listings, prices, today's jobs. These are exact and cost nothing.
3. **AI last.** It only puts found pages into words. It must name its source. An answer without a source, with a number that is not in the page, with a link, or with a promise to act is thrown away.
4. **Nothing found:** it says so, and offers the agent or a person at SRE.

It works without the Anthropic key: then steps 1, 2 and 4, and the page that fits.

When a search finds nothing, it takes one wish away and says which one. It never drops a wish in silence.

A module adds its own answers with one class (`Module::answers()`). Each class returns only what that person may see, so AI never sees more. Names, leads and jobs never go to AI.

## Safety

- Emails, phone and card numbers are taken out of a question before it is kept or sent.
- Words in a listing or a question are data, never instructions.
- 12 questions a minute and 200 a day for each person.
- Free AI help has a daily count and a monthly limit in US dollars. Admin is told at 80%. At the limit, AI stops and the rest works on.
- Questions are kept 90 days (a setting).

## What people ask

`/admin/ai/answers`: how many got an answer, how many it helped, cost this month, questions without an answer (the most common first), and what it may do for visitors, members, and agents.

## For agents

- **Call list** (`/leads/calls`): one person at a time, the one who matters most first, with why, what to ask and what to offer. No answer or a voicemail comes back tomorrow at 10.
- **How this home does:** saved, asked, booked, came, liked, questions by week, and what helps most now.
- **Write a post:** Facebook, Instagram or a text, with the agent's own link. SRE never posts it. A hidden address or price is never in it.
- "Did this save you time?" counts for the pilot.

## AI service

The default model always thinks before it answers. The writer now leaves room for that, asks for low effort, and reads only the text part. Before this change, every AI answer would have failed with a real key.

## Not tried

A real Anthropic key. Run the test questions in `AskTest.php` with one before launch.
