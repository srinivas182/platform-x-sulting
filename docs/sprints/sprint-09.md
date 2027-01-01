# Sprint 9: agents, commission and payouts

## What leaders do, and where they stop

| Area | Leaders | Gap | Ours |
|---|---|---|---|
| Earning | PartnerStack shows new commission as pending until the company reviews it | It is mostly tied to online sales | Starts only from cleared money on an invoice, without VAT, refunds or passed-on costs |
| Explaining | Everstage, QuotaPath and CaptivateIQ trace a payout to the deal | Built for large sales teams | Every line shows its full sum in one sentence, to staff and to the person |
| Refunds | PartnerStack's help says paid commission cannot be taken back | The company carries the loss | A refund adds a line that comes off the next payout. Old lines never change |
| Questions | Dispute tracking inside the tool | Often a separate ticket | Ask and answer next to the line |
| Agents | Partner portals with training add-ons | Training rarely decides access | Checks, contract, training and approval, in that order, before any access |

## What we built

- **Commission:** dated rates, one limit for the whole engagement, a waiting time, holds with a reason, and approval by finance. Each payment is worked through once, and an hourly check finds missed ones.
- **Payouts:** one person prepares and another approves. The database refuses the same person for both. The platform makes a file for the bank and never moves money. Each person is marked paid or failed. Failed amounts go back to the balance. Every paid person gets a PDF statement.
- **Bank details:** asked for only when someone first has enough to be paid, encrypted, and shown as four digits. Entry needs two-step sign-in and the password, and every change is emailed and checked again. A shared account is flagged.
- **Earnings page:** for sharers, clients and agents.
- **Agents:** public application, checks, signed contract, five lessons with questions, approval, own leads with a permission record, tasks, proposal requests and a monthly target. Suspending closes access at once and moves open leads.
- **Ownership:** a company we may already know goes to HQ, which decides and says why.
- **Passed-on costs:** a tick on a proposal line or a separate invoice. Clients do not see the tick.

## Rules worth knowing

- An agent who shared the link is paid once, as an agent.
- A referral that cannot earn never lowers the agent's rate. But if a referral is refused after the client has paid, agent lines already made keep the closing rate. Check referrals before the first payment.
- A suspended agent keeps what was earned. Money that clients pay after the suspension earns them nothing. The agent contract must say the same.
- Someone who has earnings cannot be merged into another record.

## Checks

- Server tests: 244, of which 34 are for this sprint, with invented rates. The agreed worked examples were checked separately outside this public repository, and all nine match.
- Every screen was opened at 1440 and 360 px with the accessibility check. The walk found and fixed a slow-loading error on the agent page and a menu error in recent Chrome.

## Our own rating

| | Ease of use | Against leaders |
|---|---|---|
| Commission and payouts | 9.2 | 9.1 |
| Earnings page | 9.4 | 9.3 |
| Agents | 9.1 | 9.0 |

These are our own scores. No agent, sharer or finance person has tested it yet.

## Still open

- No server yet, so nothing is deployed.
- An accountant must say whether tax is held back from agents and sharers.
- A lawyer must write the agent contract. The training text needs approval.
- The bank file is a plain CSV. Match it to the company's bank once we know which bank.
