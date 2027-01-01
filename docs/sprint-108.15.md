# Sprint 108.15: from the booking to the last day

Asked by Srini on 1 January 2027, 21:46, 22:10 and 22:11: all six suggestions.

1. **Other days:** before arriving, the guest chooses free days and sees the price first. The new nights are kept until the owner answers. Cheaper days: what was paid too much by card goes back through Stripe.
2. **The rest:** after a deposit, a message a week before, with the button to pay.
3. **Something is wrong:** from the day of arriving until the day after leaving, with up to three photos. It goes into the chat, and the owner hears it at once. Without "It is solved" in 12 hours a person at SRE gets it.
4. **The last evening:** at 5 pm before the last day: the time, what to do before leaving, and "Stay longer" when the next night is free. The owner writes the list once.
5. **Early and late:** the owner sets the times and prices, or leaves them empty. The guest asks, and the owner says yes only when the home is ready. Only a yes adds the price.
6. **Did not come:** from the day after the arrival day. The nights that are left open again. By the rule nothing goes back (an own rule: the owner decides), and the guest reads this before booking. The guest can say "I was there": then the stay counts again and a person at SRE looks at it.

Every question has 24 hours. A no, or no answer, changes nothing.

Database: table `stay_wishes`; `stays.early_from, early_price, late_until, late_price`; `stay_trips.early_at, late_at, problem, problem_at, problem_told_at, told_rest_at, told_out_at, there_at`. New state `missed`.
