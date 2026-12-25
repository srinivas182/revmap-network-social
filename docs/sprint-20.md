# Sprint 20: Seller portal

Switches, all Off: `module.sellers` (Seller portal), `sellers.alone` (Selling without an agent), `sellers.report` (Weekly report to sellers).

## What it does
- **Property Card** (`/sell`): a private record of a home. It becomes a listing without typing anything twice.
- **Proof** that the home is theirs: one to four papers and a signature. A person at SRE looks within `sellers.hours` (24). Files are encrypted, each opening is kept in Activity, and they go 30 days after the decision.
- **Compare**: a seller asks up to 3 agents. Each answers with a percent or one amount, marketing, and how many days the seller stays. The seller sees the whole cost beside selling alone.
- **Choose and change agent**: before the agreed day the agent must say yes to end; after it the seller may go at once. The home comes off the site. A home from a CRM must be taken off there, and SRE gets a job after 3 days when it is still live.
- **Sell without an agent**: only in a state that Admin opened with the name of a lawyer and a date, after the owner ticks each step. New steps ask for new ticks before a home can go live.
- **Follow the home live** (`/sell/homes/{id}`, and in the app): people who looked, asked, booked, came, saved and shared, with advice by plain rules.
- **Weekly report** each Monday at 9, Melbourne time. An agent may add a few words, and need not do anything.
- **For agents**: owners who ask (`/sellers`), and a card on each listing to invite the owner, let them read new chats, write to them, and ask them to pay.

## A coupon, in one sentence
The agent prepares the home, the seller pays for the package, and the home goes live. (`listings.pay_by`)

## Rules in the code
- An owner without an agent is `listings.by_owner`, with `agent_id` as the owner. `Contracts/OwnerGate` says what is missing; without proof, an open state and ticked steps nothing goes live.
- The address of a proved home cannot be changed.
- The public page says "For sale by the owner", never the name. Buyers write through SRE. Ask SRE does not book calls with an owner.
- Page views count one person once a day. No name is kept. The agent, the owner and robots are not counted.
- The seller sees numbers, not who the buyers are. When the agent lets the seller read chats, the words beside the box tell the buyer first, and phone and email stay hidden.
- Nobody at SRE decides on their own papers. The database refuses it too.
- No page or report says what a home is worth.

## For the lawyer
The steps for each state in Admin, Sellers. They come from public pages of the states and guides, and no lawyer has read them. Also: the words a seller signs, and the rule for ending with an agent.

## Not tried
Real papers of owners, real mail, a real payment, real CRM files after a change of agent.
