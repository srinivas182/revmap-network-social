# Sprint 75: the reports of 29 December, 9 pm

38 points from Pooja, Neha, Hitesh, Srajana, Shalu and Sudhir.

## Fixed
- **Invite links** open Join, not the home page. Copy my link copies only the link.
- **Photos**: a photo that is there already says so. Before, nothing happened, and people thought that the third photo does not upload.
- **Map** above the floor plan for every property. When the address is hidden, the map shows the suburb and says so. Schools and distances never use that point.
- **Payments (HQ)**: a new bank account says from when it can be chosen, and where the number of days is set. The wallet says "You asked for this money" until SRE sends it.
- **Rewards**: the sum step by step, with GST, for HQ. The member sees what is divided and their part.
- **Compare agents**: a tray with faces, and a page of its own that can be sent to somebody.
- **Share window**: photo, price, address and the SRE logo on top.
- **Approvals**: View beside each file. Photos open in a window, a PDF in its own tab.
- **Messages**: the agency stands behind the role. Two people with one name also show the day they joined.
- **Emails** need a real address (a@b is refused) everywhere. **Websites** must be public. **Phone** fields take no letters.
- An ABN that cannot exist says why.
- Search order in one line, "Next inspection" in place of "Next open time". Menu title "Properties". The role stands under the name.
- Land and building size without the sentence in square metres. No star on the day and time of an open home.
- Ideas: newest first, or what matters most first.

## Two switches for HQ, both on
- **Agencies can add listings** (`listings.by-agency`)
- **Agencies can take offers** (`offers.by-agency`). Off: the office still sees the offers.

## Tests
`NinePmTest`, and new ones in Offers and Ideas. No change to the database.
