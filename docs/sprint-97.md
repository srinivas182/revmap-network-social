# Sprint 97: compare on a phone, and contact details in a review

Asked by Shubham on 31 December (points 20 and 21).

1. **Compare Properties on a phone.** Two homes fit next to each other from 320 pixels. More homes go to the side, inside their own area. Each value has its name above it.
   Cause: words for screen readers in the table made the whole page wider than the phone. The rule in `app.css` keeps them inside, for every area that goes to the side.
2. **Contact details in a review.** A phone number, an email or a web address is refused under the field, and what was typed stays. The answer of the agent has the same rule.
   Rude words still go to a person at SRE, because a hard review must never be stopped by a machine.

Tests: `ReviewsTest` (six refusals, nothing saved), and a walk at 320, 360, 390 and 1280 pixels with two and four homes.
