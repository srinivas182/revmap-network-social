# Sprint 18: tax, and money to the bank

Off until Admin turns it on. Two switches: **Tax and payments to members** (`module.payouts`) lets members fill in their details and ask. **Send money to the bank** (`payouts.send`) lets real money leave.

No money leaves until all of these are there: the name of the accountant who approved the tax rules, the business name and ABN on invoices, Airwallex in Integrations, and the second switch. The page **Payments** says what is missing.

## Tax details (18a)

Five steps, on the website and in the app: who, tax, address, bank, sign.

| Who | What we ask | What happens |
|---|---|---|
| A person, hobby or private | They sign that it is a hobby or private | Nothing is held back |
| A person with an ABN | ABN, looked up in the government register | Nothing is held back |
| A person in business without an ABN | Nothing more | 47% is held back when they take out more than $75 in a tax year |
| Company, trust, charity | ABN | Nothing is held back |

- The exact words that someone signed are kept with their signature.
- Small payments count together, so splitting one amount does not avoid tax. This is stricter than the law may ask. The accountant decides.
- A person at SRE looks when something does not fit: another name in the register or at the bank, a kind that does not match, one bank account for two members, a charity, or no answer from the register.
- The register is asked again just before each payment. When an ABN ended or GST changed, the money goes back to the wallet and the member goes through the steps again.
- Bank details and addresses are encrypted. Members and lists show the last three numbers only.

## Tax papers (18b)

- **Recipient created tax invoice** for a member who is registered for GST, when SRE is registered too. Otherwise a **payment note**. If the bank sends money back later, an **adjustment note**.
- Numbers follow each other with none missing (SRE-R000001). A paper is never changed: the database refuses it.
- GST is inside the reward, or on top of it. That is one setting, off (inside) until the accountant decides.
- A table of a tax year for the accountant: Payments, **Table for the accountant**.

## Withdrawals and approval (18c)

1. The member types an amount and sees first what the bank gets.
2. The money leaves the wallet at once and stands under "on its way".
3. One person at SRE prepares the payments. Another agrees. A large payment needs two who agree. Nobody may touch a payment to themselves. The code checks this, and the database refuses it too.
4. A new bank account waits 3 days, and the member gets an email that cannot be switched off.

Limits, all in Settings: smallest $20, $10,000 a week for one person, $50,000 in one go, large from $5,000. A value outside the normal range gives a warning before it is saved.

## Airwallex (18d)

- Each batch and each payment has a number of its own, made before anything is sent. Before every step the job asks Airwallex what it already has, and adds only what is missing. So a line that goes dead at any moment never pays twice. There is a test for each moment.
- Before it goes, the job counts again: the same payments, the same total, and nothing else. If not, it stops and a person looks.
- A payment that the bank cannot take goes back to the wallet with a reason, and the others go on.
- Every ten minutes `payouts:follow` asks how far each payment is. Once a day it looks at everything that arrived in the last three weeks, because a bank can send money back later.
- A batch that stopped can be tried again, or taken back while Airwallex has not started it.

## To check before real money

- **Accountant:** the table above, the $75 rule, 47%, GST inside or on top, the paper's format, the words that people sign, and the yearly reports to the tax office about held back tax.
- **Airwallex:** nothing here was tried with a real account. Try all steps in their Demo mode first: the reason code for payments, names of people with one name, and the approval flow in their own app.
- Bank details are typed by the member. No bank confirms the name before the first payment.
