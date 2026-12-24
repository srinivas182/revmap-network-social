# Sprint 11: messages, alerts and help

Off until Admin turns it on: **Messages** (`inbox.on`), **Help centre and help desk** (`support.on`), **Alerts by text** (`messages.texts`). The last one replaces the old switch for new leads by text.

## Conversations

- A question on a home, an agent or an advert starts one conversation with the one person it is for. It hangs on the lead: an answer in Messages counts as an answer to the lead.
- **Who reads it:** the person who asked, the agent of the lead, and the owner and office staff of that agency who may answer messages. Nobody else, SRE included. When a lead goes to someone else, the conversation goes with it. Who leaves an agency loses it at once.
- **No account?** The answer goes by email, a few messages in one, about a minute later. The email has a private page to answer on. When they join with the same email, everything is in their inbox.
- Photos and PDF only, up to 10 MB, five at a time. They are encrypted, and a photo loses the place where it was taken.
- A link to a home shows as the home itself.
- **Bank details, gift cards or crypto in a message** show a warning to the reader. The message still comes.
- **Block** stops both ways, and the other one is not told. **Report** gives SRE that message and the two before it. Each look is written in Activity. SRE can keep it, remove it, or stop the person from writing to others.
- Saved replies fill in the first name, the home, the price and the next open home. What we do not know stays visible as `[price]`.
- AI drafts an answer from what was said: 1 credit. It never sees an email address or a phone number.
- Sellers read along where allowed when sellers arrive (sprint 20).

## Alerts

- Every module tells a person through `Notifier`, never straight by email. The same news has the same key, and is told once.
- On the site, always. By email or text, as each person chooses for each kind. Codes, bills and safety always go by email.
- A message is emailed only when nobody read it for ten minutes, and once until they do. The email names who wrote, not what.
- Quiet hours are 9 pm to 7 am for texts, by the person's own clock. They can hold emails as well. What waited comes together.

## At once

The `live` service (Laravel Reverb) tells an open page that there is something new, and the page then asks for it. The words never go over that line. Set `REVERB_APP_KEY` and `REVERB_APP_SECRET` in the server's `.env`. Without them pages look every few seconds, and everything still works.

## Help

- `/help` has pages that Admin writes, a search, and "Ask SRE". While someone types a question, pages that may answer it show first.
- Each request has a time to answer: 24 hours, and 2 for safety. Admin can change both.
- The help desk shows who waits longest first, and beside each request: who they are, their roles, what they asked before and what they did last. Notes stay inside SRE.
- After it is done, we ask if it helped. "Not yet" opens it again.

## Emails

One design for every email, with a button that also works in Outlook for Windows. Admin sees each kind under **Emails**, and can send a test to themselves.

## Answers by email

People can also reply to the email itself, once Brevo receives email for a domain of ours. The steps are in Admin, **Help pages**. An out-of-office reply is left out.

## Kept for

24 months after the last message, then the words and files are removed.

## Not tried yet

Real emails in Gmail, Outlook and Apple Mail, real texts, Brevo receiving email, and a real AI answer.
