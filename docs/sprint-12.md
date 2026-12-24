# Sprint 12: Admin centre

Off until Admin turns it on: **Two people for sensitive changes** (`control.second-person`) and **Report a home** (`listings.reports`). Turn both on before launch.

## To decide

One queue for everything that waits for SRE: new members, agencies and groups, new licences, adverts and changed adverts, reported homes, reported messages, refund questions, refunds that failed, and changes that need a second person.

- Each thing has an owner and a time from the first minutes. The person whose job it is comes before someone who may do everything; then whoever has least to do. Anyone who may decide it can take it over or give it away.
- When time is up, the owner gets one alert. When the same time passes again, everyone with full access gets one.
- The times are settings. They start at 24 hours for members and adverts, 12 for reports, 48 for refunds.
- Each person sees only the parts they may open. The dashboard follows the same rule now: no money numbers for someone who may not open Money. A test fails when a new Admin page has no part of its own.

A module adds its own things with one class (`Module::work()`).

## Two people

Asked by one, done when another agrees:

- giving or changing access to Admin
- a refund, when all refunds of that invoice reach $500 (a setting)
- more monthly credit for an agency
- business name, ABN and GST on invoices, the $500 limit, and this switch itself

Taking access away and lowering credit never wait. The change is checked again when it is agreed. With nobody else who may open that part, one person can still work. A question ends after 7 days.

## Members

One role, or a whole agency, can be paused and opened again, with a reason. Listings stay on the site.

## Refund questions

A customer asks on the invoice. SRE gives it back, or says no with a reason that the customer reads. One question for each invoice in 30 days.

## Reported homes

Anyone can report a home. SRE takes it off with a reason for the agent. It stays off, also when the CRM sends it again, until SRE puts it back.

## Adverts: places and income

Each postcode: homes, places taken of three for each spot, income in 12 months, and who waits. First comes where most homes and most empty places are. A price for one postcode changes with one press, also in a price that is planned. Paused days already come back by themselves (sprint 6).

## Settings

- Find any setting or switch by a word.
- **Only I try it:** the new value counts on your own screen, and nobody else's. Nothing that is saved, sent or charged uses it. A band shows it on every page, with "Stop" and "Give everyone". Settings that need a second person cannot be tried.
- **Changes before:** who, when, why, and "Put back".

## Later

Bonus release, tax rates and the rules engine come with rewards and payouts (sprints 16 to 18). They use the same queue and the same second person.
