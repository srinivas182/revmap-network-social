# Sprint 90: the package form of the old admin, and small points

| Who | What they saw | What it is now |
|---|---|---|
| Hitesh | A listing package could not be set up as in the old admin | One page: package for agent or seller, listing type, package type, fair start fee, commission tiers with add and remove, both network payouts, and an example that counts while you type |
| Hitesh | The percentages were the same for every package | Each package has its own. A copy stays with every sale, so a later change never touches a paid home |
| Shalu | A seller who had paid was asked to pay again by a new agent | The agent reads that the seller has paid, and puts the home on the site |
| Neha | After paying, the seller still had the message "choose a package" | It is read by itself when the home has its package |
| Neha, Shalu | One invoice held the payment and the refund | The refund has its own number, day and PDF |
| Shalu | A member did not see who brought them | "You joined through ..." on Who joined and on the network tree |
| Neha | An approved home said only "Not on the site yet" | The seller reads that the agent puts it on the site, and what is still missing |

## How it is built

- `Rule::$split` stands in the product and is copied to the line of the bill, as the rest of the rule. `Receipt` hands it on, and `Terms::forPackage()` puts it over the live rule. `reward_sources.terms` keeps the result.
- `Rule::$for` says who may buy a package: agent, seller or both. A package for one of them wins over one for both.
- A package without own percentages uses the reward rules, as before.

## Not copied

The old levels 70, 10, 7, 5, 5 and 3 of the marketing bonus. Wes decided on 30 December that the best five who shared get it, by points.
