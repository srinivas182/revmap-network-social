# Sprint 108.3: the calendar of a stay

- `/host/calendar`: all homes under each other for four weeks, and one home to change. Two presses close nights or open them again.
- Calendars of other sites (iCalendar) are read every half hour. We keep only the nights, no names and no notes. When a site does not answer, the nights we know stay closed, and the owner hears it once after half a day.
- Our own calendar for other sites has the nights that are closed here. Nights that came from another calendar are left out, so two sites never send the same nights round and round.
- The address of a calendar is locked. Addresses inside our network are refused.
- The page of a stay crosses out taken nights, and shows the next free weekends with the whole price. A guest can arrive on the day another one leaves.

New tables: `stay_calendars`, `stay_blocks`. New command: `stays:calendars`, every 15 minutes.
