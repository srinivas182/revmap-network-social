# Sprint 116.6 to 116.8: photos that say the room, missing fields in red, and the offer form by type

From the meeting with Wes and the reports of Shalu and Pooja, 2 January 2027.

| Who asked | Built |
|---|---|
| **116.6 Wes:** name the photos | Each photo says its room (a list of 22) and can have a description. With AI on, the rooms are filled in after the upload, and a description is suggested. The agent keeps or changes it. Visitors read it under the photo; a screen reader reads it too |
| Agents did not see that photos can be dragged | A sign on each photo, and one sentence above them |
| The writer should use the photos | It gets the rooms and the words of the agent as facts, never the pictures of people and never the address |
| **116.7 Wes:** "Finish it" opened the first step | It opens the first step that misses something, with these fields in red, and then goes to the next one |
| Seller Paid should stand out, and 12 months | "Recommended" at Seller Paid. The cost calculator says what 12 months cost |
| Signs for features, a lighter blue | Each group and the common features have a sign, with darker words |
| "New" beside Stays (Srini) | On the top right corner of the word |
| **116.8 Pooja:** the offer form by type | Express interest: name, email, mobile, a first price. Show intent: no conveyancer. Serious buyers: every step |
| The agent did not find the details of a buyer | A button "See all details" on every offer |
| The word Social moved on the old site | It moves slowly again, and stands still for people who ask their device for less movement |

AI sees only small copies of the photos, and answers from a fixed list. An answer that does not fit is thrown away. Domain and realestate.com.au show photos without a room; some CRMs let the agent type a caption for each photo by hand.

Switch: `listings.photo-rooms`. New columns on `listing_media`: room, by_ai, hint.
