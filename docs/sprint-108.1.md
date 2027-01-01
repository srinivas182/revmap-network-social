# Sprint 108.1: Stays, first part

SRE Stays shows holiday homes. SRE only advertises them: the guest books with the owner and pays the owner.

- Two roles, Guest and Host, on the same login. Who joins for Stays gets only that role and sees only its pages. Everyone else sees nothing new until they add a role.
- Host adds a stay in six steps: the place, photos by room, what it has, price, booking, send. Each step is saved.
- Before a stay goes live: five photos, a price, one link to book or pay, the right to let it, and a yes to the owner's terms. The words of that day are kept with name and time. HQ can change the terms, and each change is a new version.
- A registration number is needed in NSW and WA. HQ sets the states.
- HQ looks at each stay, and at each new link of a stay that is live. The old link stays until then.
- The street, the notes of the owner and the papers are not for guests. Papers and notes are locked.
- Links that hide where they go are refused.
- Switch `module.stays`: off on a new server, on for the test site. Twenty sample stays on the test site.

Also: names in the network list are easier to press on a phone.

Next: 108.2, the page of a stay.
