# Sprint 108.5: the fee, boost and featured

- One fixed fee for each home and month: $39 for one, $35 each from two, $29 each from six, or ten months for a whole year. HQ changes every number. The first month is free, once for each address.
- Paid on Stripe's page the first time, and from the same card after that. Not paid: a reminder on the day and on the next one, hidden after two days, and back at once when it is paid.
- **Pause:** costs nothing. Paid days are kept. A home that comes back is a standard home.
- **Boost:** any amount from $5 for one month. More stands higher among the standard homes. More on top of a boost that runs counts until the same day.
- **Featured:** twice the fee for one month. A larger card with three more photos, on top of the list. Neither goes on by itself.
- "Latest added" shows the newest day first, and the homes of one day in the order of what was paid. The list says that owners can pay to stand higher, and a featured home says so.
- 30% of our fee without GST goes to who introduced the owner, as many levels as HQ sets. Settled on the day of the payment, ready after 14 days, and taken back with a refund.
- Switch `stays.fee`. Nobody is asked and nobody is hidden while SRE cannot take a payment. When it opens, every owner has a week to read about it.

Also on a phone: the last long lists of homes (open homes, Canva, home report) are now the sheet with street and suburb.

New tables: `stay_plans`, `stay_orders`, `stay_free_months`, `stay_payments`, `stay_parts`. New command: `stays:fees`, each morning.
