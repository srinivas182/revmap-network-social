# Sprint 99: feedback of 31 December, 6 pm

Asked by the team in five files. Every point is built, or explained in the retest paper of the person who wrote it.

## Joining
- The last invitation link a person opens counts. There is no question "who invited you?" any more. The credit for sharing one home stays with the first sharer for 90 days.
- An invited seller without an account goes from the email to "Create your account", with the email filled in. One with an account goes to signing in. Both come back to their home.

## Money to the bank
- Name, BSB and account number are checked at their own step. An ABN is looked up when its 11 numbers are there.
- Money may be asked for while SRE still checks the details. HQ cannot put it into a bank file before that check, and it comes back to the wallet when HQ refuses the details.
- My rewards has a card "Where your money goes" with the bank account.
- The list of invoices names each refund and its number.

## Banners of SRE
- HQ, Money, Banners of SRE: picture, link, places, first and last day, order, on and off, delete, seen and pressed in 30 days.
- Places: between the homes in the search, and on the page of a home below Inspection, below Floor Plan and at the right.
- A paid advert always comes first in its place. A banner fills a place nobody bought.
- Links: only http and https, never an address inside our own network. A press goes through our own address, so the page never holds a link we did not check.
- Not on Early Access homes.

## Small things
- The same address twice in the list of a client: one message, under the field.
- The help page has no empty boxes, and smaller gaps.
- "No internet" shows only when the page really could not load, after one more try.
- Only homes for sale can be raised with a boost.
- The publish page names the button to press.

## Added at 6:30 pm (Shalu, Sudhir)
- CRM: the same question from two files or CRMs is shown once, and one answer is for all of them.
- Lead form: the line above the buttons names each wrong field, and the form moves to the first one.
- Leads: the window closes after "They moved in" and "They bought a home". A message also shows above an open window.
- Tables: all cells of a row stand on one line.
- After paying the fee for a referral the bill opens, with its paper. It opened "My adverts" before, which an agency does not have.

## Database
Adds `banners` and `banner_days`. Nothing is removed. Going live keeps the banners and clears their numbers.

## Not changed, on purpose
- A script typed into chat or mail shows as words and never runs. Refusing such words would also refuse honest text with < and >.

## The SNB did not go up after a raise (Sudhir, story 36-2)
A home whose second half of the package still had to come could be raised and paid, but the rewards stopped with a
fault on test servers (`Reward::source` was read one by one). The raise was paid and nothing was added.
- Repaired in `Engine::bonusNow`, with a test that fails without the repair.
- `events:try-again` sends failed news about money once more, every hour, for three days. So the raises that were paid
  before the repair are counted by themselves.
