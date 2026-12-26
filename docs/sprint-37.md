# Sprint 37: trust

Switch: **Reviews of agents** (`module.reviews`), Off at first, in the wave "More for everyone".

## Reviews
- Only someone with a proof can write: sold, let, bought, rented (from the listing and the leads) or came to a visit (checked in). One review for each person and agent; it can be changed and then says so.
- After a sale or rental we write to the seller and the buyer, whoever they are: one email after 3 days, one reminder after 7. The agent cannot stop or choose. People who only visited get no email; they see the question on the page of the agent and under Reviews.
- An agent may ask a past client who is not on SRE, for a home that they sold or let here. The review then says "The agent asked for it". Not colleagues, not themselves, 20 in a day.
- Every review gets the same check of its words, whatever its stars: phone number, email, web address or swear word waits for SRE. The rest is live at once.
- The agent may answer, with help from AI, and may complain. The review stays until a person at SRE decides. Five reasons only. The writer reads why.
- Nobody pays or is paid for a review, and no credits are given for one. ACCC: genuine reviews that are negative may not be held back or removed.
- Shown on the home, the agent, the agent finder, and for search engines (`aggregateRating`). Rules and counts: `/reviews/rules`.
- When a member closes the account the words stay, without the name.

## Badges
Licence checked; Answers within N hours (middle time over 90 days, unanswered questions count); Top rated (4.5 from 5 people); Answers reviews (8 of 10). They come and go by themselves.

## On the listing
- Up to four agents. The first gets the questions; the others stand under them, see the home in My listings, and it counts on their page. From ReaXML (`listingAgent` 2 and up, by email) or by hand.
- Agent Price Guide: a PDF by hand or from ReaXML (`attachment usage="statementOfInformation"`). A home for sale in Victoria without one gets a reminder. It leaves the page when the home is sold.

## Checked posts
A post is proven when a real person comes from that place: "People came from Facebook" in My shares. No points and no screenshots: paying for posts would make every post an advert.
