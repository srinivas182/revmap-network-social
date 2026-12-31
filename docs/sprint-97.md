# Sprint 97: compare on a phone, reviews, and the open points of Pooja

Asked by Shubham on 31 December (points 20 and 21).

1. **Compare Properties on a phone.** Two homes fit next to each other from 320 pixels. More homes go to the side, inside their own area. Each value has its name above it.
   Cause: words for screen readers in the table made the whole page wider than the phone. The rule in `app.css` keeps them inside, for every area that goes to the side.
2. **Contact details in a review.** A phone number, an email or a web address is refused under the field, and what was typed stays. The answer of the agent has the same rule.
   Rude words still go to a person at SRE, because a hard review must never be stopped by a machine.

Tests: `ReviewsTest` (six refusals, nothing saved), and a walk at 320, 360, 390 and 1280 pixels with two and four homes.

## The open points of Pooja (Retest 11 and 13, 31 December)

3. **Early Access in the search.** `/search?early=1` is the same page, with the map, the cards and every filter. The homes stand in a table of their own (`search_early`), so no other page, map, saved search or address can show them by mistake. Only a person who may open them gets an answer: a member after the days of the agents, a guest for the home of the invitation, and agents. Without a key it goes to `/early`. After paying, a member lands there too.
4. **Authority** stands in the step Details, with the auction beside it.
5. **Who pays.** An agent who may pay chooses between the agency and themselves.
6. **Confirm your mobile** stands at the top of My profile. On a test server the code is the test code.
7. **Visibility.** Before the start the agent may show everything, also with an expression of interest. A tender stays sealed, and HQ decides for each state.
8. **Conditions.** One switch: with or without conditions. The list is gone.
9. **Inspections.** “View inspections” shows the times. With none planned: “Book a private inspection”.
