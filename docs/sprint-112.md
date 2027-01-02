# Sprint 112: questions about a stay go to its owner

Wes, 2 January 2027: “This question is either answerable by AI, or the question goes to the property owner, not SRE. We are not a security company, we are not police, we do not insure them, we do not answer questions about the property or the owner. We get paid to promote people's properties. We need to make all this really clear.” And: “Wording should be: Delete this property.”

## What the others do
- **Airbnb:** a guest writes to the owner before booking. The same questions come again and again, and the answers help nobody else.
- **Stayz / Vrbo:** “Ask a question” with an account. An assistant answers from the page only.
- **Booking.com:** questions and answers stand on the page, but staff check them first, which takes days.

## What we built
1. **Ask SRE knows the stay on the screen.** It reads the page: features, prices, times, rules, bond, parking, and what the owner answered before. It is clear about what the page does not say.
2. **How far it is.** The owner fills in the beach, shops, cafes, transport, airport and doctor. Ask SRE then answers “How far is the beach?”. Without it, AI may say what is generally known of the town, and never invents a distance.
3. **What nobody knows goes to the owner.** The button says “Ask Emily, the owner”. The question is filled in already. The owner gets a message under the bell and an email, and once more after a day.
4. **One answer helps everybody.** The owner can show it on the page, without the name of who asked. Ask SRE uses it from then on.
5. **The form for SRE** has “Question for the owner” as the first choice on a stay, and no “For agents and agencies” in Stays.
6. **What SRE is, in the same words everywhere:** on the page, before booking, in the form, in the report window and in the answers of Ask SRE. SRE only advertises. It does not own, manage, insure or guard the property, and is not the police.
7. **“Delete this property”** in the Property Card and in My stays.

## Safe by design
- AI never gets the street, the notes, the way in, or a name or email of a guest.
- The owner sees the first name and the question, not the email.
- The words about what SRE is not are fixed. AI never writes them.
- At most five open questions of one person about one home. A hidden field catches programs.
