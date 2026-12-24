# CRM links in the agency and agent back office

Menu: **Integrations**, for agency owners, office staff, agents and property managers.

## How homes come in

| CRM | Way |
|---|---|
| Soldly | The agency adds the private address from Soldly's Feeds page. We look every 15 minutes |
| Eagle, Reapit | The CRM sends each change |
| VaultRE | The agency asks VaultRE; we give the words |
| Rex | SRE asks Rex |
| Another CRM | A ReaXML address, or our private link |
| Any of them | A ReaXML file, added by hand. This works before the CRM company has added SRE |

## Switches (Off at the start)

- **Agencies connect their CRM**: the page itself.
- **Agents connect their own CRM**: an agent can add one beside the agency's.
- One switch for each CRM. Soldly can go on at any time; nobody else has to do anything.

## Rules

- The owner and office staff see and manage every link. An agent sees the agency's link and their own, and changes only their own.
- A home in two CRMs shows once. The first link looks after it. We match the unit, number, street and suburb; "Rd" and "Road" are the same.
- Pausing a link lets its homes follow another link that has them. This is how an agency moves CRM. Homes the new CRM does not have stay as they are.
- A home typed in by hand is taken over when the CRM sends the same address.
- If two CRMs use one number for different homes, both homes are kept.
- An agent's own CRM can never take over a colleague's home. When the agent leaves, that link stops.
- An address may not point inside our network, is kept encrypted and is never shown again in full.
- A home that has gone from a collected file is reported to the agency, never removed.
- A pause by SRE can be ended only by SRE.

## Known limits

- A home whose street is hidden in the file cannot be matched by address.
- The Soldly link was tested with files in the same shape as Soldly's code writes, not with the live site.
- Soldly's own partner connection (instant updates, plan checks, enquiries back) is a later step. It needs SRE's packages first.
