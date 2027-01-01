# Sprint 107.1: Property assessment, for any home

From the need of Wes of 1 January 2027, with his sample ("Property Quality Assessment") and the preview that Srini approved.
Switch: `tools.checks` ("Look at a home"), the one of sprint 38. It is the same tool, grown.

## What a person can do
- **Property assessment** (`/my-homes`): every home they look at, with its score. Any address works. A home that is on SRE opens with its photos; another one keeps the address, a link and what they type. Nothing is copied from another site.
- **Look at a home** (`/home-check/12`, or `/home-check/s5` for a home from elsewhere): one question on each screen over a photo that moves to what it asks about. Five faces: poor, weak, okay, good, great. Also "Not sure" and "Not here", which count for nothing. One press goes on by itself. Photos, a few words, and rooms of their own.
- **Just talk**: say or type what you see, and it becomes marks. They show first, and count only after a yes.
- **The answer**: a score from 1 to 5, and a serious problem above it, never hidden in the average. With a question for the agent: sent after a yes for a home on SRE, copied for another one.
- **Which one fits you?** (`/compare`): press what matters, and the best match lights up. Parts, partner, price and costs stand below.
- A home from elsewhere stands in the saved folder beside the others, and people of that folder can look at it and rate it too.

## The list
41 things in four parts: the list of Wes, with power, pipes, heating, storage, layout, next door and shops, which SRE had already. Ten of them are the quick look. What is hard and expensive to change counts three times.

## Rules in the code
- Everything is private. Only people of the same folder read it, unless the writer switches that off. Never a public rating of someone's home.
- Photos are encrypted, and go when the home, the check or the account goes.
- "Just talk" gives AI only the words and the names of the things: no address, no name. Without AI our own rules sort the words.
- The marks of before (good, okay, problem) became good, okay, weak.
- Before opening day the folder of these photos is cleared too. It was missing on that list.

## Not in this part
Alerts, two partners side by side, and totals for agents and HQ: 107.2.
