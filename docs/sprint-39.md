# Sprint 39: meet and talk

## Part one: video calls (`module.meet`, Off at first)
- Someone who books a call chooses **By phone** or **By video**. For a private visit: **At the home** or **By video**, where the agent walks through the home with a phone.
- It stands there only when a room is sure: the agent's own room (Google Meet, Zoom, Teams, Webex, Whereby), or Google Meet or Zoom in Integrations. Order: own room, Google Meet, Zoom.
- Both people get our own link, `/meet/...`. It stays the same when the time or the room changes. The door opens 15 minutes before and closes an hour after. It says who is already there, and has the phone number for when video fails.
- The room is made in the background, with four tries, and once more when someone stands at the door. One Zoom host can run one call at a time, so a second host is taken when the first is busy.
- A visit by video is not part of the driving route.
- Agents see their calls under **Video calls**: coming, who came, and who did not.
- We send people only to services on our list. The address of a room is encrypted. The guest and the address are forgotten after 30 days. We record nothing.
- Not tried: real Google and Zoom keys.

## The XML reader
A file that names other letters, such as UTF-7, could hide its own definitions from us. Nothing came out, and now every file is read in our letters only. Five attacks run in the tests.

## Ask SRE answers and does
See `ask-sre.md`. Every role can ask about their own work from any page of the back office, and tell it what to do. Found on the way: an AI-built workflow was refused as soon as it held a number that the wish had in words ("two hours"), so with a real key almost none would have been built. It is right now.

## Contacts (`module.contacts`)
- For agents, agency owners, office staff, property managers, buyers agents and advertisers. Under Leads in the menu.
- Three ways in: the file that every CRM can export (CSV or vCard), the people who already wrote as a lead, and by hand. There is no import from a private address book, such as Google: an agency works with the people in its CRM.
- We read the names that CRMs give their columns: tags, birthday (without the year), settlement, sale, appraisal, last contact, agent, what a buyer looks for, and yes or no to emails. The page shows what is in the file before anyone is added.
- The person who brings the file says who these people are: our clients, they said yes, or not sure. It is written down with the date. Someone who said no in the CRM stays a no.
- An agent sees their own people. The owner and the office see everyone, by tag and by agent, and only they can download the list.
- Someone from a lead goes by themselves after 24 months without a note. At most 50,000 in one agency.
- The assistant can find a contact, add one and write a note.

## Campaigns (`module.campaigns`)
- Ready emails in groups, one switch for each:
  - Agent, agency owner and office: Stay in touch, Buyers, Sellers, Win the next listing (16 emails). A buyers agent has the first group.
  - Property manager: Renters, Landlords, Everyone. The lease dates come with the CRM file.
  - Advertiser: My customers, from the jobs won in Leads and from Contacts.
  - Community group: My supporters. Two managers share the switches. Socialiser: My network, only the first level.
  - Seller: My sale. Buyer: My move. They choose up to 25 people. We ask each person once, and nothing goes before a yes. A no counts for every member who asks later.
  - HQ: Members.
- To members (supporters, network, HQ) it goes only when they said yes to emails with news.
- The words are the same for everyone. The logo, colour, from name, address for answers and signature are of the agency and its agent, and there is place for one line of their own, without a link.
- They go by themselves between 9 am and 7 pm by the clock of the reader, once for each moment. `campaigns:send` runs each hour.
- One a day and three a week for one person in one agency. A birthday, thank you, visit and "your home is live" always go.
- Nobody gets one who did not agree or is no client. The stop button works at once for the whole agency, also from the mailbox itself, and stays after the next file.
- It stays shut until **Settings, Who approved the campaign emails** is filled and email is on. An agency needs its ABN, because the law asks who sends the email.
- Another part of the platform can add moments: see `App\Platform\Moments\ProvidesMoments`.
- Opened counts pictures that load. Some mailboxes load none, some load them all, so it is a guide and not a promise.

## Brevo
Until now our link to Brevo left out the address for answers, attachments (the calendar entry of a visit) and the sender's name. They go with it now, and a test checks it.

## FTP
`ftp-on.sh` keeps ports 50000 to 50100 free, so the server never gives one to a call of its own and FTP always starts.

## Group rooms (`module.rooms`)
- One room for each community group. A manager opens it, and every manager is a moderator: remove a message, keep one on top, ask someone to wait a day or a week, take someone out, let only managers write, close the room.
- A supporter says yes to four short rules and joins. Nobody is put in. They can silence it or leave.
- Words and homes from our site only. A supporter cannot post a link to another website, because that is how a payment trick spreads. No pictures in this first version.
- Three reports hide a message until somebody looked. HQ sees reported messages with six lines around them under People, Group rooms, and in its work list. It can remove, stop a person from writing to anyone, or close a room. It cannot read along.
- Someone whom you blocked in Messages is not heard here either.
- One sign on the site and the phone until you look. No emails.
- The words are encrypted in the database. They go after 12 months (`rooms.keep-months`), a removed message after 30 days, and everything of a person who closes the account.
