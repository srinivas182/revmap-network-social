# Sprint 67: enquiries and leads apart, subscriptions that change, and no more white pages

Points of the team on 29 December: Hitesh R1-4, R1-9, R2-1; Neha NF-02 and 7.

## Enquiries and leads

- **An enquiry** is a question that somebody asked on SRE: about a home, an agent or an advert. **A lead** is a person that an agent or a member brought.
- Each has a page of its own, with a board and a list, its own stages, and its own numbers. An enquiry is no longer shown as a lead too.
- The page of an enquiry shows the home (photo, price, status, rooms) and the person (role, phone, email, since when, what else they asked).
- **Make a lead of it** moves an enquiry to Leads with its messages and history.
- **New lead** on the agent's board: buyer, seller, tenant or investor. The same person is not written down twice.
- Members and socialisers have **Leads** too: the page to send a buyer, seller, tenant or investor, and to follow each step.
- Members and socialisers have **Enquiries**: what they asked, and the answers. Messages keeps the chats between members.
- Two signed-in members are always two enquiries, also when they share a phone number.

## Subscriptions

- **Monthly to yearly** at once, for the difference: the paid days that are left come off the price of the year.
- **Yearly to monthly** from the next payment, with one press. No paid day is lost.
- Nothing changes until the payment is done. Before, someone who closed the payment page had the other plan.
- **Free days over and nothing paid**: dashboard, leads, contacts, campaigns, workflows and other work pages close, and lead to the subscription page. Enquiries, messages, visits and homes stay open, because buyers wait there. HQ can switch this off (`subscriptions.locks`).
- **Who joined** shows each member what came from subscriptions: who, which step, what share, and when it is ready.

## No white pages

- A page that breaks shows what happened, with a button to open it again. Our monitor hears it.
- An answer that is not a page, such as while a new version starts, shows a short message. Before, it covered the screen with an empty white box.

## What the others do

As we know their public pages: realestate.com.au Ignite and Domain Agent list enquiries by home, without own stages. Rex and VaultRE have stages and types of leads, and are separate products with their own price. None shows an enquiry with the home, the person and the chat on one page, and turns it into a lead with one press on the portal itself.

## Tests

`LeadsTest` (2 new), `SubscriptionsTest` (4 new), and changes in `InboxTest`, `SellersTest`, `HandsTest`.
