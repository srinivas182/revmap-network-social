# Sprint 43: the right line at the right moment, and 50 more posts

Srini, 27 December 2026: he likes "Not sold yet? You do not pay again" on the price page, and asks for more lines like it, and ten more ready posts of each kind.

## The lines
One line on a page, never more, at the place where somebody decides.

| Page | Line |
|---|---|
| Prices, page for sellers, selling costs, start of My home, cost card of a home | Not sold yet? You do not pay again |
| Page for agents | Taking over a home that did not sell? |
| Compare Agents | You may change your mind |
| Suburb | Thinking of selling in (suburb)? |
| A home that is gone | Be the first to hear of the next one |
| Page for buyers and FAQs | Who gets my details when I ask? |

- The number of months is the setting of HQ (`billing.owner-months`), read in one place: `PackageLife::ownerMonths()`. While owners cannot buy a package here, the lines about packages do not show.
- The landing page stays as it is.
- The answer to "Can I list my home myself?" on the page for sellers was old. It now follows the switch.

## The posts
- 20 for each kind of reader, 100 in all. The first 50 did not change, so links that people shared still work.
- Four reasons to choose from: Fair and clear, Saves time, Together, For a smile.
- The page opens with the readers that fit the role. New posts come first.
- A post about something that is still Off does not show. On a site where little is open there are fewer than 100.
- No promise of money and no name of another company. A test reads every post for that.

## For the lawyer
The lines above, and the 50 new posts in `app/Modules/Sharing/MoreInvites.php`.
