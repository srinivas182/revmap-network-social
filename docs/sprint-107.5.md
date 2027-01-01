# Sprint 107.5: Property Card, from agent to owner

Switches: `module.records`; `records.soldly` for the door to Soldly (off until both sides have the key).

## What it does
- **Agent at an appraisal**: "Start one for an owner". The agent walks through the home with the owner, takes the photos, and sends the card. The owner says "Yes, this is my home" and it is theirs alone. Or "No", and it is deleted.
- The card that waits also shows under Property Card, for who proved that email.
- **Your agent**: who started the card stands there as the owner's agent. The owner can change it or have none. Choosing tells nobody and binds nobody.
- **My own home in the comparison**: from the card into "Homes I look at", with its photo, size and rooms. So a buyer sees if a new home is better than theirs.
- **Commercial**: nine features of their own (Boardroom, CBD access, Fit-out funding, Freeway access, Lease incentives, Loading docks, Outdoor space, Shower facilities, Signage options), only for commercial homes in the form, the search and the card. An office gets its own first rooms.
- **Door for Soldly**: a seller there says yes once. Soldly sends the card, and gives the seller a link. They sign in or join with the same email, and take it.

## Rules in the code
- The agent ticks that the owner said yes before the first photo. Without an answer, everything is deleted after 60 days. From Soldly after 30 days.
- After the yes the agent sees nothing of it: files move, and links of helpers end.
- The link opens the card only for the email it was sent to, proved by a sign-in. Anybody else does not even see the address.
- A card for an owner never stands under the agent's own homes for sale.
- Soldly signs each call, as for its listings. Its call opens no account and shows nothing.

## What Soldly sends
`POST /soldly/cards` with `Soldly-Signature: t=<seconds>,v1=<hmac sha256 of "t.body">`: `id`, `email`, `agreed_at`, `home` (unit, street_number, street, suburb, state, postcode, category, beds, baths, cars, land_m2, house_m2), `rooms` (kind, name, long_m, wide_m, area_m2, ceiling_m, floor, walls, ceiling, bench, heating, window_type, window_cover, window_size, window_locks, storage, notes), `things` (room, name, brand, model, power, serial, paid, bought_on, warranty_until, stays). The answer has `id` and `link`.
`POST /soldly/cards/{id}/photos`: `room` (its place in the list, from 0) and `photo` (base64), one by one, 60 at most.
