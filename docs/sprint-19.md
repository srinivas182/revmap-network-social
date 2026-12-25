# Sprint 19: Share and earn, and community groups

Everything is Off until Admin opens it: `module.groups` (Community groups) and `sharing.earn` (Share and earn page).

## What it does
- **Share and earn** (`/share`, and in the app): good homes to share, how far people came (opened, asked, booked, came, bought), the member's own link, and a ready post for each home. A post has words for Facebook, Instagram or a message, and a picture in three shapes. AI can write the words for one credit. The member posts it; nothing goes out from here.
- **The ad line.** While rewards are on, every message, post and picture from a member starts with a line that says they may earn. It cannot be removed on the page, and it must start with "Ad". The words are in Settings (`sharing.ad`, `sharing.ad-group`).
- **Group pages** (`/groups`): name, photo, story, goal, what was raised, homes shared for it. SRE looks at each page and each change before the public does.
- **Who gets the reward.** A supporter chooses Me or a group each time they share. The last choice is remembered. The page of a group always starts with that group.
- **Money to a group** goes only to a bank account in the name of the group, and two managers must agree. The same for the bank account and for who manages.

## Rules in the code
- A group has a hidden account of its own in the ledger. Nobody can sign in as it. Its mail goes to its managers.
- The person who asks cannot agree. The database refuses it too.
- Two accounts that use the same browser do not count as two managers.
- A new manager can agree after 3 days (`groups.manager-days`).
- A group always keeps two managers.
- SRE staff cannot handle a payment of a group they manage.
- A supporter's name is on the page only after they say so, as first name and one letter.
- A group page never says that a gift is tax deductible. That needs a status at the tax office that we do not check.

## Not tried
A real Anthropic key, the real ABN register, a real bank payment, Facebook and Instagram on a real phone.

## For the lawyer
The two ad lines, the words on a group page, and if a group needs a fundraising licence in its state for money that comes this way.
