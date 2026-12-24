# Sprint 10: inspections

Off until Admin turns it on: **Booking and running visits** (`inspections.on`), **Visit reminders by text** (`inspections.texts`).

## Times

- **A home from a CRM gets its open times from the CRM.** Nobody can change them here, so the two cannot differ. A home typed in here gets its times here, once or each week.
- A time keeps its number when the CRM moves it. Another hour on the same day is the same open home. Who booked gets one email with the new time. A time that is gone, or a home that leaves the market, cancels the bookings.
- Every time is by the clock of the home: Perth is Perth time.
- **Private visits** are off until an agent sets hours. Buyers see only what is free, two weeks ahead: open homes and other visits are left out. The agent says yes, names another time, or says no with a reason.

## Booking

Name, email, phone, how many people. No account. The link in the email opens the visit: change, cancel, directions, calendar. That link is a key, so the page never shows it; it goes only to the inbox.

A reminder goes out the day before, and a text two hours before when texts are on.

## At the door

- The agent's screen shows a code. A visitor scans it, types a name and a phone number or email, and is in.
- The code works from one hour before to two hours after.
- **Weak signal:** what the agent types stays on the phone and goes by itself later, once, with the right time. A visitor's phone goes on trying too. The page must be open already: opening it for the first time without any signal does not work. That comes with the app (sprint 15).
- Someone who does not say yes to contact is counted, and gets no lead and no email.

## Calendars

- Each email about a time carries a calendar entry with the same number, so a change moves it and a cancel takes it away.
- Each person also has a private calendar address for Google, Apple and Outlook. They look again when they want: Google can take some hours.
- The calendar of someone who left an agency is empty at once.

## The day

Stops in order, one link for the whole drive in Google or Apple Maps, and a warning when two are at the same time or less than 15 minutes apart. It does not know the driving time.

## After

- Ten minutes after the last open home of the day, the agent gets one email: thank your visitors. The words are ready. They read, change and send.
- AI can write it: 1 credit. It knows the home, the price and the next open time, never a name.
- The visitor answers with one press: like it, not sure, not for me; the price; what next. The answer goes to the lead, and moves the score.

## Kept for

24 months, then names and contact details are removed.

## Not tried yet

Real text messages, a real AI answer, and the calendar entries in real Google, Outlook and Apple calendars.
