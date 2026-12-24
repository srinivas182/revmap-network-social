# AI and credits

Every module asks for AI through `Assistant\Contracts\AiDesk`. To add an AI helper, add a case to `Task` (name and usual cost) and call `ask()`. The price then shows by itself in Settings and on the credits page. On a page, use `ui/ai-tools.tsx`.

## Rules

- AI writes, a person decides. It never publishes or sends.
- It may use only the facts it is given. An answer with a number that is not in the facts is refused.
- No credit is used when it fails, is cut off or makes up a number. A request lost in a crash is given back within 20 minutes.
- An agency shares one purse. The owner can set a monthly limit for each person. An agent alone has their own purse.
- Free credits start again on the 1st, Melbourne time. Extra credits never end.
- Without the key or the switch, "Start it for me" makes a plain draft with no AI.

## Starting values, all changed in Settings

100 free a month for an agency, 30 for an agent alone. A draft takes 2, an improvement 1. These are first guesses. Set them again once the real cost is known; Admin shows the tokens used.

## Where AI comes next

| Sprint | Helper | Credits |
|---|---|---|
| 5 | Plain-word search | Free for buyers, paid by SRE |
| 7 | Advert words; buying credit packs | Yes |
| 8 | Lead score with reasons (rules, not AI), lead summary, reply drafts | Score free, the rest yes |
| 9 | Weekly agency summary | Yes |
| 10 | Follow-up after an inspection | Yes |
| 11 | Reply drafts in messages and support | Agencies yes, SRE staff no |
| 13 | Ask SRE | Free for visitors |
| 19, 20, 25 | Social posts, seller report, adverts | Yes |

A lead score uses only what the person did on SRE, such as visits and saved homes. It never uses name, age, background or where someone comes from.
