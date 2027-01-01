# Sprint 107.3: Property Card

Switch: `module.records`. Off until HQ turns it on; on for the samples of a test server.

## What it does
- **Every member** keeps their own home under **Property Card** (`/property-card`). It is the same card as in "My home for sale", so nothing is typed twice. The first rooms are there at once, from the number of bedrooms and bathrooms.
- **The home in photos**: each room is a photo. A ring shows how much is done, and one line says what comes next.
- **A room**: photos, how long and wide (drawn from above), floor, walls and benchtop chosen from pictures or in own words, heating, windows, storage, own lines, notes. A room can be copied. Everything saves by itself.
- **Appliances**: brand, model, what it runs on, price, month, warranty, serial number, receipt, and whether it stays with the home. Each can be a point on the photo.
- **Read the label**: the owner takes a photo, puts a black bar over the serial number and presses the button. AI gives brand and model. SRE pays for it, up to the daily limit.

## Against others
Listing forms of portals start when somebody sells. Inventory apps for insurance do not know the home, its rooms or its sale. Here it is one card, from the day somebody moves in to the day they sell.

## Rules in the code
- Only the owner. HQ staff get "not found", too.
- Photos, receipts, prices and serial numbers are encrypted. Photos lose the place where they were taken.
- AI gets the covered photo and nothing else. An answer that looks like a serial number is thrown away. The covered photo is not kept.
- Taking the home away, or closing the account, deletes every file. A home with papers, agents or a listing ends under "My home for sale" first.
- New tables only. The reset before go-live clears them.
