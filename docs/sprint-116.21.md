# Sprint 116.21: nights are free at once when a guest turns back (Shubham, 2 January 2027)

- While a guest pays for a stay, the nights are kept, so that nobody else pays for them too. A guest who came back without paying left them locked for about half an hour. Now Back on the page of Stripe, or Back in the browser, closes the payment page and frees the nights at once. Nobody can pay on a closed page.
- Did the guest pay after all, or does Stripe not answer? Then nothing is freed, and the page of the trip says what is true.
- Only a guest who closes the browser still leaves the half hour: Stripe ends a payment page after 30 minutes at the earliest.
- Inspections: the button "People" of an open home is called "QR code and people" (Sudhir 48-3).
