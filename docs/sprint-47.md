# Sprint 47: the test mailbox works beside Brevo

Srini switched Brevo on for the test server on 27 December 2026. From then on an email to a made-up address (@sample.test) went nowhere: not to Brevo, and not to the mailbox either. The team needs those emails for the test stories (invitations, visits, reviews).

Now, on the test server only:
- **A made-up address** (.test, .example, .invalid): the email goes to the mailbox of the test server, and never leaves it.
- **A real address**: Brevo sends it.

Nothing changes on the live server.
