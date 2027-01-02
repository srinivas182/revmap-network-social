# Sprint 111: an invoice is where people look for it

Srajana, points 14.1-1, 14.1-2 and 14.1-3 of 1 January 2027: “after paying, the invoice is not visible to the agent”.

## What was wrong
The invoice was there. The button “View invoice” opened the general page, and that page began with “Waits for the monthly bill … these have no invoice yet”. The real list began two screens lower.

## What we changed
- “View invoice” after paying opens that invoice. A later payment (the difference, the rest) comes back to its invoice too.
- On Invoices the list “Every invoice” stands first. What waits for the monthly bill stands under it: three lines, and a button for all.
- The page of a home shows its own invoices, with state and PDF. `SeenBills` decides for both pages, so nobody sees more there.
- Somebody with an agency who looks as a member gets a button that changes to the agency.
