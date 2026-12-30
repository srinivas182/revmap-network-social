# Sprint 89: more of the 6 pm points

| Who | What they saw | What it is now |
|---|---|---|
| Pooja | Early Access for a member was crowded, with four pay buttons | Homes first. "Your membership" with one button "Add more time". Suburbs open with one press |
| Pooja | No way from the search to Early Access | "Early Access (number)" in the order list, and in the filters on a phone |
| Pooja | A home sold on the monthly bill of an agency gave no word to the people who shared it | My rewards says "Waits for the agency" until the bill is paid |
| Pooja, Hitesh | After check-in at the door nothing came | Email to the visitor, alert to the agent, buttons Sign in, Join and Dashboard |
| Hitesh | No follow-up after a visit | Once a week: the price and the next open home. It stops with one press, when the visitor said "not for me", or when the home is gone |
| Neha | SRE could not see the network of a member | Network tree under People: who stands above a person, who stands under them |
| Neha | Refunds were hidden inside the payment | Each refund has a line of its own, also in the export |

## Notes

- `inspections.weekly` is a new switch, Off at first. The emails go by day only, and one person gets one email for each home.
- A member still looks only down the tree and sees short names. Only staff with the area People look up.
- `Receipts::notPaidYet()` names homes whose first payment stands on a monthly bill.

## Leaders

Rex and VaultRE let an agent build a weekly buyer email by hand. realestate.com.au sends price changes only to people who saved the home. Here a visitor hears it without an account, and stops it with one press.
