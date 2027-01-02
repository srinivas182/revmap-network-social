# Sprint 116.17: who pays and who earns, the package form, and the second feedback of Wes

## Money that says what it is for (Hitesh, 2 January)

- The lists of Rewards for HQ name the type of each line: an introduction with its level, the SNB, or the part of SRE. They show the percent, the sum it is a percent of, how it was paid, and the invoice.
- An agent who pays alone, without a monthly bill of the agency, gets the bill for boosts and upgrades, and earns the seller bonus on their own homes.
- The package form asks only what fits: a rental has one fee in dollars, no SNB and no second part. Commercial rent is typed for a year.

## Payouts with Stripe

- Stripe opens an Australian account only as a recipient, or with card payments together with transfers. We ask for one and then the other. When both are refused, HQ reads both answers.
- News from Stripe that comes while the switch is off no longer says that the signing secret is wrong. Stripe sends it again later.

## Property assessment and Property Card (Wes, second feedback of 2 January)

1. The photo stands still while the questions change.
2. Invite stands beside the score, and opens the people of the folder with one press.
3. "Rate it together" is at the top.
4. Street name takes only the name. A whole address is taken apart: unit, number and street go into their own boxes, here and in the other address forms. The card and the assessment also check it on the server.
5. Many photos at once, up to 100, for owners and agents.
6. AI finds the room of each photo, after a press that says so. It sees the photos and plain words such as "Bedroom 2": no address, and no name that somebody gave a room. Switch `records.photo-rooms`, off by default.
7. Every room can be changed, and every photo can have a name. Nothing is a must.
8. Photos and rooms can be dragged. A list and arrows do the same on a phone and with the keyboard. The PDF and the listing follow the order.
9. Many photos in each room.
10. 52 kinds of rooms in groups, with a search, and any other name.
11. The link for a photographer opens the whole home: every kind of room, also new ones.
12. A photographer sends all photos at once. AI sorts them only when the owner left that on.
13. "Remove" in place of "Take out".
14. The PDF stays as it was.

The menu of sellers says "Sell my home", so it does not look like the Property Card.

## Checks that really run

Since 116.5 the checks on GitHub ran only a small part of the tests, because the tool that divides them did not see the tests of the modules. `test-part.sh` divides the files itself, and stops when a file did not run. A full run found two tests that did not know the new price guide rule. Nothing in the site was broken.

Headings of a part have one size everywhere: 20 on a computer and 18 on a phone.
