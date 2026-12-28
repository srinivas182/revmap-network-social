# Sprint 57b: the address file from your own computer

**Why.** Geoscape gives G-NAF Core through ShareFile, and ShareFile asks for proof that a person downloads it. So our server cannot fetch it.
An admin downloads the ZIP, and sends it to us from the new page Admin → Addresses.

## What others do, and what we do better

| Who | How the official addresses come in | What is missing |
|---|---|---|
| Listing portals | Bought address services, or their own data team | A technician does each update |
| Agency CRMs | A paid address service per search | A price for every search, and it stops when the account stops |
| SRE now | One page, one button, no technician, free official file | |

## What it does

- The file goes in pieces of 8 MB (smaller by itself when something on the way allows less). A broken line is tried again. Choose the same file later, and it goes on where it stopped.
- It shows percent, how much is sent and how long it still takes.
- It takes the ZIP of Geoscape, a ZIP around that ZIP, or the table itself. Only the chosen states are read.
- The table is read straight from the ZIP. A name inside the ZIP never decides where we write.
- What was there before stays in use until the new addresses are in. The file is deleted after reading, and an unfinished one after three days.
- Only staff with the area Integrations can open it. The server checks its free room first.
