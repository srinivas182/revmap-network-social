# Sprint 93.1: marketing and promotion

Srajana, 30 December, 9 pm. The old site has a main menu with three pages. They are here now, under **Marketing and promotion**.

| Page | What it does | What is better than before |
|---|---|---|
| Boost property ranking | Property, current SNB, amount, new SNB, total, Update SNB | The new bonus stands there before anyone pays. The dialog says what is not promised |
| Campaign details | Four numbers, and each home with launch, end, status, shares and offers. Filter, sort, export | It also shows how many people came from the shares, and homes that were shared without a campaign |
| Canva promotion | Opens Canva with templates for homes | Photos, words and the own link of a home to take along |

## Rules

- The amounts of a boost come from HQ, under Boost and Featured. On the test server they are $55, $110 and $220, as examples.
- An offer that was taken back does not count.
- Canva has its own sign-in, in its own window. SRE never sees that account and builds no copy of that page.
- Two switches: `offers.campaigns` and `sharing.canva`.
