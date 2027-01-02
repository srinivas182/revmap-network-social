# Sprint 117.2: File storage

Agreed by Srini on 2 January 2027. Wes owns the account, the files and the bill. Stage stays on its own server for now.

What leaders do: most sites save a photo straight into a store from abroad, and an upload fails when the store is down.

Ours: a tile in Integrations, File storage (DigitalOcean Spaces, Sydney), with a guide of eight steps and a test.

- Two stores and two keys: photos, and private papers. Nobody opens either of them without our key; our site hands out the files.
- A file is always saved on the server first. Every five minutes new files go to the store, and once a day all are compared.
- Copy all files. Make room on the server: files older than 7 days are compared byte by byte, and only then leave. Bring all files back.
- A file that is only in the store opens as before, also while the switch is off.
- What is deleted here is deleted there. When the store does not answer, it is tried again until it is gone.
- A store knows its site. Stage cannot write into a store of the live site, and the other way round.
- Without a store everything works as before.

Code: the disks "media" and "local" are of the kind "kept" (KeptFiles), so no other module changed. Command: files:store.

Found on the way: the reset before opening day (platform:fresh-start) did not take away listing photos, offer papers, chat
files and some other folders. Now it does.

Checked with a stand-in of the store on our computer: 7,171 files copied and compared. Not yet with a real DigitalOcean account.

Database: adds store_states and store_goodbyes. Rating: 9/10.
