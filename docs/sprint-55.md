# Sprint 55: the serious faults of round 2

- **Sold.** A browser sends the sold price as text, and the step that keeps the buyer wanted a number. The home was sold and then the page broke. The price is a number now, and the home and its buyer are kept together or not at all.
- **Paying for a boost as an agent.** The bill was written for the agency, which this agent may not open, so the way back from Stripe ended in "page not found". Someone who may not spend for the agency now pays on their own name.
- **A payment is never lost.** When a message of Stripe does not arrive, we ask Stripe ourselves every ten minutes. Before, an order was dropped after three hours without asking.
- **Sold and let homes** offer no package.
- **Old pauses.** A role that SRE paused before sprint 52 now counts as paused by SRE, so nobody can switch to it.
- **Sharing for a group.** The share window says that people and rewards count for the group. "Who joined" says how many people joined for a group.
- **Stripe test.** It checks the publishable key, that both keys are of the same mode, and that a webhook with our address is there. When something reaches the address with a wrong signing secret, the page says so.
- **Workflows** are in the menu only when the role is open.
