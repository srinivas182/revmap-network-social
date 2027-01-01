# Sprint 108.13: booking stays on SRE, and a map that is never an empty box

Asked by Srini on 1 January 2027, 21:22 to 21:30.

## Booking

Before, "Book with Emily" sent a guest to the owner's own website. Our made-up owners sent everybody to the old site.

- One button "Book" and one page `/trips/new`: the days, the whole price, how to pay, the rules, one button. Everybody can read it. Sending it needs an account, and after signing in or joining the guest is back on the same page.
- **Owner without Stripe:** the guest pays at the property. The owner says yes or no. With the yes come the address and the chat.
- **Owner with Stripe:** the guest chooses a card (all, with a discount if the owner gives one, or a part) or the property. A card books at once.
- An owner with Stripe can switch "Pay at the property" off. It is on by default.
- The nights are kept while the owner decides. After 12 hours we ask the owner again. After 24 hours the guest hears that no answer came, and the nights are free.
- One guest can have three bookings that wait.
- "I booked this already", the owner's own booking page and its links are gone from the pages. The fields stay in the database.
- Test servers only: Emily's guests pay with the test card into SRE's own test account of Stripe. It never works with real keys or on the live site.

Database: `stays.pay_at_home`.

## Map

| Before | Now |
| --- | --- |
| One try, and then an empty box with "Directions still works" | A second try by itself. Then words in the box, with "Try again" and "Open the map" |
| One missing street picture could show the message | Only a map that does not start at all counts as failed |
| Every change of days opened a new map | The map stays while the place is the same |

"Open the map" of a stay shows the area only, never the address.
