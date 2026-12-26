# CRM links in the agency and agent back office

Menu: **Integrations**, for agency owners, office staff, agents and property managers.

## How homes come in

| CRM | Way |
|---|---|
| Soldly | The agency adds the private address from Soldly's Feeds page. We look every 15 minutes |
| Eagle, Reapit | The CRM sends each change, or by FTP |
| VaultRE | The agency asks VaultRE; we give the words |
| Rex | SRE asks Rex |
| Another CRM | A ReaXML address, or our private link |
| Any CRM except Soldly | **FTP, FTPS or SFTP.** The agency enters the server, port, user name, password and folder, and presses Test connection. We look every 15 minutes. This works before the CRM company has added SRE |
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

## FTP, two ways

**The CRM has a server, and we collect:**

- Eagle leaves files on an FTP server today. The agency enters that same server here, so nothing changes in Eagle. If the server changes, the agency enters the new details and tests them.
- Test connection signs in, opens the folder and reads the newest file. It saves nothing.
- We only read. We never change or remove a file on that server.
- Files are read oldest first, each once. A file sent again under the same name is read again. A file younger than 20 seconds waits for the next visit.
- The details are encrypted and the password is never shown. A saved password is sent only to the server it was given for.
- SFTP: we remember the server's key. If it changes, we stop and ask before sending the password.
- A server inside our own network is refused.
- Tried against real FTP servers (new and old kinds) and an SFTP server on our own machine. FTPS was tried only as far as refusing a wrong certificate. Not tried with Eagle's own server.

**The CRM sends, and we have the server:**

- The agency presses Get my FTP details and gets a server name, a user name, a password and its own folder. The password shows once; a new one ends the old one.
- FTP (port 21) and SFTP (port 22). The CRM may leave, replace and remove files, and can never read one back or see another agency.
- We read a file about a minute after it is complete. A file in an agency's folder is that agency's, whatever code is in it, unless the code belongs to another agency.
- Too many wrong passwords block that address for a while.
- The server is the `ftp` service in `compose.yaml` (SFTPGo). It asks the app at each sign-in, and keeps no accounts.
- Tried with the same program on our own machine: FTP and SFTP, files to drafts, wrong passwords, reading back and leaving the folder.

To switch it on, run `bash /srv/sre/deploy/ftp-on.sh` once on the server, as root. It makes the secret, picks free ports (21, or 2121; SFTP 22, or 2022 when people sign in to the server itself on 22), opens a ufw firewall, starts the server and tells the app its name. A firewall of DigitalOcean in front must allow the same ports and 50000 to 50100. The name must lead straight to the server, not through Cloudflare.

Not covered yet: photos sent as files beside the XML. We take photos from the addresses in the XML. Real files from Eagle will show if this is needed.

## Known limits

- A home whose street is hidden in the file cannot be matched by address.
- The Soldly link was tested with files in the same shape as Soldly's code writes, not with the live site.
- Soldly's own partner connection (instant updates, plan checks, enquiries back) is a later step. It needs SRE's packages first.

## How the FTP server is kept safe

- An agency presses Get my FTP details itself. Until then it has no login. The password is random, 20 signs long, shown once, and we keep only a mark of it.
- A login can leave files in its own folder. It cannot take one out, see another agency, or run a command.
- We open only files that end in .xml, as text, and nothing in them is ever run. Other files are never opened and go after 7 days. Outside definitions in XML are not read. At most 50 MB a file and 2 GB a folder.
- Photos are fetched from the addresses in the file, never from inside our own network, and made again as new pictures.
- A new home comes as a draft. The agency still chooses a package.
- The server is a box of its own: it sees only the folder for incoming files, not the papers of people, not the database. No rights, read only, 256 MB at most.
- Fifteen wrong tries block that address for a while.
- Plain FTP does not hide the password on the way. SFTP does, so agencies should choose SFTP when their CRM offers it.
- Keep the image new. Before live, look for a newer version of SFTPGo.
