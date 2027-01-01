# Sprint 108.2: the page of a stay

- `/stays/{name}`: large photos, a travel ticket with the days and the whole price, a walk room by room, what makes it special, good to know, roughly where it is, and the owner by first name. Own look, so nobody takes it for a home for sale or rent.
- One price with every fee. Nights without a price of their own cost as much each as in the longest shorter stay that has one.
- Book: what it costs, the owner's rules, the guest terms, and then the owner's own page. "You book and pay with the owner. SRE only advertises this home."
- We count who looked and who went on, as numbers for each day without names.
- The street is never on the page. The map has a point that is some hundred metres off.
- Anyone can report a stay. HQ keeps it, or takes it off and tells the owner why.
- Stays are in the list for search engines, only while the switch is on.

New tables: `stay_days`, `stay_reports`.
