# Sprint 108.14: after the booking

Asked by Srini on 1 January 2027, 21:44 and 21:46.

- **Chat:** opens by itself with a card payment, and with the yes of the owner for "Pay at the property". Photos and PDFs could be sent before already.
- **The owner cancels:** a reason is needed, and the guest reads it. What was paid by card goes back through Stripe with the same press. If Stripe says no, the stay is cancelled all the same, and the owner sends the money with "Give money back".
- **The guest cancels:** the owner sees what goes back by the own rule (1, 7 or 14 days before, or nothing), can change the number, and sends it with one press. The guest hears it.
- **Stay longer:** the guest sees the next nights and what each costs more, up to 14, or that another guest comes. The owner says yes or no. With a yes the same trip gets the new day to leave and the new price, and the chat stays open longer. With a no, or no answer in 24 hours, the guest leaves as planned.
- The price of more nights is the price of the long stay less the price of the short one.
- **The rest by card:** after a deposit, or after staying longer, the guest pays what is left by card, or at the property.

SRE never holds the money. Payments and refunds run in the owner's own Stripe account.

Database: table `stay_trip_payments`; `stay_trips.extends_id` and `stay_trips.ended_by_owner`. New state `joined` for a question to stay longer that the owner said yes to.
