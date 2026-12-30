# Sprint 84: members get their money

**Why.** Airwallex did not approve the account. The owner decided on 30 December: SRE pays from its own bank, with Stripe Connect as a second way, and Monoova later after a contract. Everything is in Australian dollars.

## Ways to pay, under HQ, Integrations

| Way | How it goes |
|---|---|
| Bank transfer by SRE | HQ prepares, another person agrees. HQ downloads one bank file (ABA) or a table, pays it at the bank, and types the receipt number. Every wallet then says "In your bank", and members get an email |
| Stripe payouts (Connect) | A member shows ID and bank at Stripe once. After the second yes the money goes by itself. The wallet says "In your bank" only when Stripe says so |
| Monoova | A place in the list. The connection is written after the contract |

A member chooses on "Move money to my bank". Somebody who is not finished at Stripe is paid by bank transfer.

## When something goes wrong

| Case | What happens |
|---|---|
| One payment comes back, also days later | HQ presses "It came back". The wallet has the money again, and the tax paper gets a correction |
| The bank did not take the file | HQ takes the whole batch back |
| The Stripe account of SRE is empty | The batch waits and says so. After money came, "Try again" goes on |
| A member has a closed account at Stripe | Only this one comes back. The others are paid |
| The line goes dead in the middle | We look first at what Stripe has. Nobody is paid twice |
| SRE changes to another Stripe account | Members connect again. The code stays the same |

## Nobody shared the home

HQ gives the bonus to one or two community groups. Those in the suburb of the home stand first. Nobody can choose a group that they manage.

## Leaders, and what is better here

| Leader | Their gap | Here |
|---|---|---|
| Share and earn programs | One way to be paid, often only once a month | Bank or Stripe, at any time, from $20 |
| Accounting programs | One person can pay out alone | Two people always, three for a large sum. The database refuses it too |
| Payment apps | "Paid" is shown when it was sent | "In your bank" only after the bank or Stripe said so |

Our mark: 9 out of 10. Real-time payments come with Monoova.

## Safety

- A test server never moves real money: live keys of Stripe are refused there.
- Account numbers stay encrypted. The bank file can be downloaded only while it waits, asks for the code again, and each download is on the record.
- Nobody can prepare, agree to, mark as paid or return their own payment.
