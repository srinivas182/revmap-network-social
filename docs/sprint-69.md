# Sprint 69: serious faults of the evening, 29 December

- **After a payment** an agent saw "We could not find that page". An agent may pay with the money of the agency since sprint 66, but could not open that bill. Whoever paid opens it now, and no other bill of the agency.
- **An enquiry of a signed-in member did not open** for the agent (sprint 67). The day "On SRE since" was a moment and not a day. Every day on every page takes both now, with a test.
- **"Accept" in an invitation did nothing** when the person works for another agency. The page says why, and leads to My roles. The owner reads it when he invites.
- **Every agent of a home** sees its enquiries. The main agent is still the one who is told.
- An enquiry about a home whose older enquiry became a lead is a new enquiry. Before, it went into the lead and was not under Enquiries.
- **Featured Properties** stands in one row of four on a computer, like the old website.

## Tests

`LeadsTest`, `BillingTest`, `OneRecordTest` (one new each), `format.test.ts`.
