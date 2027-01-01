# Sprint 108.6: trips, chat and the way in

- "I booked this": the guest tells us the days, reads the rules and agrees. The owner gets a message and says yes or no with one press. Asked again once after a day.
- With a yes: the nights close, the guest sees the address and the way there, and a chat opens. How to get in and the wifi come on the day before.
- The chat closes two days after the last day and can still be read. Bank and card numbers are refused there.
- Either one can cancel. The nights open again, and the money is between them.
- The owner writes the way there, the way in, the wifi and good to know once for each home. It is locked.
- **Smooth payment (`stays.pay-path`, off):** the guest pays on the page of the owner's own Stripe account and comes back booked. No fee for SRE, and we never hold the money. The nights wait 32 minutes. Only what Stripe says counts, also for a guest who never came back. Ask the lawyer before this is on for real guests.

New tables: `stay_trips`, `stay_accounts`. New column `threads.ends_at`. New command: `stays:trips`, every five minutes.
