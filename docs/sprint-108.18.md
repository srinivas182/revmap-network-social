# Sprint 108.18: Stays prices by the week

Asked by Wes and Srini on 2 January 2027. Hitesh, point 12-8, is in it too.

## What others do
Airbnb takes a part of each booking, about 15.5%. Other holiday sites sell a year, or take a part too. Nobody shows a plain price a week.

## What we built
- A price a week: $30 for one home, $27 each for 2 to 5, $22 each from 6. A featured home is $50 a week, all together.
- The card is charged every 4 weeks. A whole year at once costs ten months. The first 4 weeks are free, once for each address.
- HQ sets all of it on one page: Revenue settings, Stays prices. A table beside it counts while HQ types. Only staff with the money area open it, and saving asks who it is.
- A wrong order is refused: more homes never cost more for each, and a featured home is never cheaper than a normal one.
- When the price goes up, each owner whose card we charge reads it before the next payment.
- An order keeps the weeks of the day it was made (`stay_orders.weeks`).
- Hitesh 12-8: “Try it” on Seller lead value shows one sum, the sold price times the percentage.

## Notes
- The old settings a month (`stays.fee-one`, `-two`, `-six`, `stays.feature-times`) are not read any more.
- The cycle in `stay_plans` is still called `month`. It means the weeks that HQ has set.
