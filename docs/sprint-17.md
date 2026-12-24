# Sprint 17: ledger and wallet

Off until Admin turns it on: **Wallet** (`wallet.on`). Nothing is paid out yet: that is Sprint 18.

## The ledger

- Every movement is one entry with two or more lines, and the lines together are always zero. The database refuses an entry that does not balance.
- Nothing in it can be changed or deleted, also not by a developer with a normal query: the database refuses it. A mistake is put right with a new entry.
- Each entry carries a mark made from its content and the mark before it. If someone changes an old entry in the database files, the marks no longer fit.
- Every night at 03:20 `ledger:prove` counts everything again. The result stands on top of **Ledger** and in Platform health.
- Accounts: paid by customers, kept by SRE, set aside for people who share, and for members: pending, being checked, available, paid out.

## How rewards come in

The engine of Sprint 16 decides; the ledger only writes down where the money stands after each step. Writing the same step twice changes nothing. `rewards:run --all` at 02:50 looks for payments that were missed and brings them in.

A refund after a reward was ready makes the wallet smaller. When it goes below zero, the next rewards fill it first; nobody gets a bill.

## My wallet, on the website and in the app

- Available, pending, being checked, paid to you.
- Each movement with its reason, its number and what was left after it.
- What comes, and on which day.
- A statement for each month and each tax year (July to June): on the page, as PDF and as a table for Excel. An email says when a month is ready.
- **Ask us to look again** on a reward that was refused: once, with a reason. Another person than the one who said no decides.

## For SRE and the accountant

- **Ledger**: what SRE owes members, what is available to them, what SRE kept, each account with start, change and end.
- Two tables for Excel: every entry, and what each member is owed.
- **Correct** adds or takes money with a reason that the member reads. A second person agrees first, when that switch is on. Nobody corrects their own wallet.

## To check with an accountant

- Whether rewards need an ABN, withholding or a yearly report to the tax office, and from what amount.
- What SRE books as income and what as money owed to members.
- Texts on the statement. It says that it is not a tax invoice.
