# Sprint 110: agents by what they work with

Asked by Srini on 2 January 2027, with a drawing on the front page.

## What others do
The large portals let you look for an agent by suburb or name. Commercial and rural agents stand on other websites. We found no portal that asks at the start, with the same signs as for homes.

## What we built
- **Question when joining:** agents, agencies, buyers agents and property managers choose Residential, Commercial, Rural, one or more. It is needed to send the check. HQ sees it beside the licence.
- **My profile:** they can change it. Who never answered is asked there.
- **Front page:** the three signs stay when Agents is chosen. Stays is not there, because agents do not sell it.
- **Agents page:** All, Residential, Commercial, Rural. It works with a name, with a suburb, and for agencies. An agency does what its people do.
- The card and the page of an agent say what they work with.

## Notes
- Kept in `agent_profiles.works_in`. Nobody asked yet counts as residential.
- The old site has no such answer that we can read, so moved members answer it once in My profile.

## Also in it
- Photos of a home show only the picture sign and how many there are (Wes, 2 January). Less stands on the photo.
- **Cost to Buy This Home** (Wes, 2 January: the buttons do not work). They did, but in South Australia the three choices cost the same, so nothing moved. Now each choice says why. “My first home” asks if somebody lived in the home, where that matters (QLD, SA). “To rent out” shows the rent a week that pays the loan.
- The agent chooses if buyers see it: for one home under Price, or for all homes in My profile. It is on until they switch it off.
