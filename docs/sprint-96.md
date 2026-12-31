# Sprint 96: an agent raises the SNB, and paying later costs more

Decided by Wes and Srini on 31 December 2026.

## Boost and Featured
- The agent types how much the SNB goes up, from $25. The page counts what it costs, so that the SNB goes up by exactly that sum: the raise divided by the part that goes to people who share (`raise` in the reward rule).
- In a search the highest raise stands first, all of them, and the others from new to old. All raises of a home add up. The same raise: the newer home first. An order by price does not change.
- More than 30% on top of the SNB before the first raise makes the home Featured in every order: a blue label, and three more photos under the large one. That first SNB is the whole one, not the part that has grown so far (`BonusPlan::whole`).
- A home without an SNB can be boosted, and not Featured.
- It stays until the home is sold or withdrawn. HQ can set days (`boosts.days`, 0 = no end).
- What was bought by the day runs to its end, below the raises. `boosts.by-snb` Off brings the old way back.
- HQ changes $25, 30% and the days under Boost and Featured.

## Paying later
- `billing.later-extra`, 10%, on the page Listing plan. Only for an agency that publishes on the monthly bill. The agent sees both prices, and what paying now saves.
- What is bought already does not change. Commissions are counted from what is paid, as always.

## Open with Hitesh
Whether 50% or 80% of a raise goes to people who share. The reward rule has the number, so nothing here has to change.
