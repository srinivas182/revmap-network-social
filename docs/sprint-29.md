# Sprint 29: From share to earned, reels and good news

Four switches, all Off at first: **Good to share today** (`sharing.today`), **Reels** (`sharing.reels`) and **Moments to share** (`module.moments`), beside **Share and earn page** (`sharing.earn`) from sprint 19. The new My shares page needs none.

## My shares
- One table: each link with people, opened, joined, asked, booked, came, bought, pending, earned, and what the money was for. It downloads as a table.
- **The sum is the wallet, to the cent.** The money comes from the rewards, and the total from the ledger. What the ledger holds beside rewards (a correction, a payment to a group) has a line of its own, so nothing is hidden. A test proves it.
- What a member shared for a group shows "To the group": that money is in the wallet of the group.
- **Where people found it**: WhatsApp, Facebook, message, email or QR code. The link carries one letter (`?p=w`). A link without it counts just the same.
- **QR code to print**, with the photo, the price and the first line about earning.
- We count who opens a link. Social networks do not tell us who only saw a post.
- Which link brought a new member is remembered from now on. People who joined before are in the line "People who joined with my own link".

## Good to share today
New today, open this Saturday, a new price (only when it went down), auction today, just sold. First the member's own homes, then suburbs they share most. The reason is on the picture only while it is true: the server asks again each time.

## Reels
- 1080 x 1920, 9 to 15 seconds: the real photos with a slow zoom, moving words, music and the member's own link at the end. **Nothing in a photo is changed, and no AI is used.**
- The three tunes are written by us (`shared/make-music.py`), so nobody else has rights in them.
- "Ad" is on the film when the member may earn.
- The server makes a film with ffmpeg in about 12 seconds on 2 processors. They have their own worker (`worker-reels`), one at a time. The same words, photos and link are made once.
- Settings: 10 reels for one member in a day, kept for 7 days.

## Moments
A pop-up, once, with a picture, a reel and words:

| Moment | Who hears it |
|---|---|
| Sold, leased | The seller and the agent |
| Found your home | The buyer, once the agent marks them |
| Your share brought the buyer | The member whose link the buyer opened |
| Just listed, first open home, auction today | The seller and the agent |
| Many people saved it (100, a setting) | The seller and the agent |
| The group reached its goal | The managers |
| A month in numbers | The agent, on the first day of the month |

- Each member can switch each kind off. At most 5 of one kind in a day, so a CRM that brings 300 homes is not 300 pop-ups.
- **The sold price only when it is public. The full address only after a yes from the seller.** When the seller is on SRE, only the seller can answer. Otherwise the agent asks them and writes the answer, and it is kept in the history. Until then every card, post and reel says only the suburb, also those of other members.
- Nothing is posted by itself. Posting straight to Facebook and Instagram needs approval by Meta, so that comes later.

## Not tried
A real post on Instagram, Facebook or TikTok, a reel saved on a real phone, and many reels at once on the real server.
