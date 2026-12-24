# Putting the app in the stores

## Accounts, in the name of the company that owns Social Real Estate

1. **Apple Developer Program**, as an organisation. It needs a D-U-N-S number.
2. **Google Play Console**, as an organisation.
3. **Expo**, for push alerts and store builds.

Use a shared company email, not a private one. Turn on two-step sign-in.

## Numbers to put in

| Where | What |
|---|---|
| Admin, Settings | Apple team number, Android signing key (SHA-256) |
| Admin, Integrations, Expo | Access token |
| Build | `EAS_PROJECT_ID` |

Apple needs an APNs key, and Google a Firebase file, for push. Expo asks for both and keeps them. Neither goes in this repository.

## Builds

`npx eas-cli build --platform all`, first to TestFlight and to an internal test on Google Play. Try it on real phones, one old and one new, before review.

## The store page

- **Name:** Social Real Estate
- **Line under it (30 letters):** Homes to buy, rent and visit
- **Description:** Find a home in Australia in your own words. Save it, ask the agent, book a visit and check in at the door, all in one place. What you save on the website is here too. Agents see their leads and messages at once, and know who to call first. No tracking across other apps.
- **Group:** Lifestyle (Apple), House & Home (Google)
- **Address for help:** `/help`. **Privacy:** `/privacy-policy`. **Closing an account:** `/close-account`
- **Pictures:** make them from the released app with invented homes.

## Privacy answers

| What | Why | Tied to the person | Shared |
|---|---|---|---|
| Name, email, phone | Account, visits, questions | Yes | With the agent they write to, after they agree |
| Searches, saved homes | To show and tell them about homes | Yes | No |
| Messages and photos they send | Messages | Yes | With the people in the conversation |
| Push address of the phone | Alerts | Yes | Expo, Apple, Google |

No tracking, no advertising number, no place of the phone, no contacts. A lawyer should check these answers with the Privacy Policy.

## Notes for the people who review it

- An invented buyer and an invented agent, each with a password, made on the live site for the review only.
- Messages can be reported and people can be blocked: open a message, then the three dots.
- Packages are not sold in the app.
