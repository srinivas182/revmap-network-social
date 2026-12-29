# Sprint 76: what the walk of every open point found, 29 December

Every point that goes out for retest was walked on a copy, on a computer and a phone, with wrong entries too. These faults were found and mended before the team saw them.

- **Confirm it is you** opens in a window over the page. Before, the page came back empty, so a person at HQ who changed the waiting days of a reward to 0 pressed Save again and saved the old 14. Pages outside the app layout keep the old way.
- **A home that is live** cannot lose its price, words, address or rooms. Before, only a draft was checked.
- **Days** in the listing form follow the clock at the home, not the clock of the browser.
- **At the door**: who is not a member sees "Join free" after the check-in, and comes back to this home. The message about a mobile that was never confirmed says what to do.
- **My profile** shows every wrong link at once.
- **A new agency**: ABN, licence number and date are filled in from the agency before.
- Two sentences said "you can look around while we check", although the dashboard opens after the yes.
- **Messages** without words of their own are plain now ("Type a whole number.", not "The field must be an integer"). They stand in `lang/en/validation.php`.
- **Early Access** had no membership on sale on a test site. The samples add the four of Wes: $19.95, $49, $79 and $119. HQ changes them under Packages.
- **Offers**: when HQ switches offers off for agencies, the button is gone and not only grey. The settings page of one part has a line of its own.

## Database

No change.

## Tests

`SignInTest`, `ListingsTest`, `InspectionsTest`, `OneRecordTest`: one new or longer test each.
