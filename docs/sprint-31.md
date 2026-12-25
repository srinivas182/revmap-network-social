# Sprint 31: Polish

Every page of every role was opened on a phone and on a desktop: 144 different pages, 487 with all roles. Each was looked at and rated. What was under 9 was changed.

## Ask SRE, bottom right
- One round button on the website, in the back office and in the app. The button in the top bar is gone.
- It stands above the phone menu and above bars with buttons. On a phone it steps aside while someone scrolls down or types.
- Pages with their own bar at the bottom mark it with `data-dock`. A script opens every page, goes to its end, and lists every button or field that the round button covers. The list must be empty.

## Menu
- The long menu (up to 30 lines) has short parts with a name: Homes, People, Share and earn, Money, Website, Platform. A page that is in no part goes under More, so nothing gets lost (`lib/menu.ts`, tested).
- "Find a page" at the top when there are more than 14 lines. The page you are on is always in sight.
- The four places at the bottom of a phone fit the role. Before, everyone had the first four lines of the menu.

## First page of each role
A module adds a picture with `ProvidesPanels`: columns, bars, parts of a whole, a goal or homes. At most four, and never one without numbers.

| Role | New |
|---|---|
| Agency, agent, staff | Where your leads stand, people who came to your homes, your homes by step |
| Property manager | Applications for each home, and a task when nobody opened one |
| Buyers agent | Clients looking, new homes for each client, what clients say |
| Member | Homes saved, saved searches, homes like those they saved |
| Seller | People who looked by day, how far buyers came |
| Community group | Raised and the goal, people who came, homes to share |
| Socialiser | How far people came through the links, homes to share |
| Advertiser | People who opened the adverts by day, where leads stand |

"Getting started" goes away when all is done. "Today" shows for every role that has something to do.

## Pages

| Page | Before | Now |
|---|---|---|
| Modules and switches | 15,400 px, on a phone 25,900 px | One line for each part, opens on a press. Four numbers on top. 2,300 and 4,400 px |
| Activity | A list | Today, this week, people, changes with a reason, days and subjects |
| SRE team | A list | People, who may open everything, safe sign-in, who was not here for 30 days |
| Help pages | A list | Pages, how many people it helped, which need work first, a bar for each |
| To decide | 11,100 px on a phone | The first 10, then "Show more" |
| Leads board | Columns up to 8,000 px | Each column scrolls by itself |
| Messages | An empty half of the screen | Who waits, how many, and "Answer Chloe first" |
| Applications | Numbers | Also which home people want |
| My sale | No overview | Five steps: your home, it is yours, your way, on the site, sold |
| Agent without homes | An empty page | A next step |
| Reward | Uneven buttons, 50 lines | Even buttons, the first 8 |

## Everywhere
- Numbers like "7 of 13" and "86%" have a bar. Cards that open something have an arrow.
- A graph without numbers says so, and draws no empty axes.
- Tables: money never breaks over two lines, 6 lines on a phone and 20 on a desktop, then "Show all".
- Empty pages have a sign, a reason and, where it helps, a button.

## Mended
- "Settings" on Offers and on Seen first went to a page that does not exist.
- "Your team" (property manager) and "Choose a package" (advertiser, buyers agent) went to pages that role does not have.
- Messages was longer than the screen on a desktop, with an empty part below.
- The ledger showed a minus as "Kept by SRE" in green.

## Rules for new pages
1. A graph answers a question, and the question is its title. No graph for decoration.
2. Key numbers on top, then what to do next, then the list.
3. A list is short first, with "Show more".
4. A link to another part asks `useMayOpen` when not every role has that page.

## Not tried
Real phones, real customers. The ratings are our own.
