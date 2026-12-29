# Sprint 64: ready for Wes, part one (29 December 2026)

Every page opened as every role, every button pressed once, and the main stories walked from start to end, with the clock of Melbourne in the browser and UTC on the server.

- **A slow line.** What someone types or presses before the page is ready is kept, and done when it is ready. Before, a fast Enter at sign-in only put the email in the address bar.
- **Address.** A postcode has to be in its state. "Melbourne ACT 3000" is refused, with the reason, in every form with an address. A postcode on a border may have two states.
- **Price.** A number in the box for words is refused, and plain numbers from a CRM show as money.
- **Too late or too early.** When something changed in the meantime, people see the page as it is now with one plain sentence. Before, a bare page with "409" could cover the screen. Public pages show these messages too.
- **Open home.** Marking a visitor too early says that it opens one hour before the start.
- **Good news** opens on the dashboard only, never over a form.
- **Copy** also works inside Facebook and on older phones.
- Dots under a photo can be pressed. Suburbs outside Victoria show without state and postcode in the search box. HQ sees no number of a part that is switched off. Waiting times no longer make a page draw itself twice.

## Part two
- **Fresh start.** `platform:fresh-start` failed on a filled site, because the activity log may never lose the number of a person. People who stand in the log now stay as a number without a name, email or phone, and everybody else is removed. HQ does not count them. The test now does what a real site does, and fills the site again after it.
- **A new version while someone is on the site.** The front door of stage waits for the new version instead of showing an error, and starts again only when its own settings changed. A page that was open fetches the new version by itself.
