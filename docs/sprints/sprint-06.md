# Sprint 6: proposals, signing, invoices and payments

Covers FR-09.1 to FR-09.8. Status: built and tested on a local copy. Not deployed, because no server has been supplied.

## What was built

- **Proposals.** Started from a lead with one button. The service, scope, exclusions, steps, approved price and terms are filled in. Totals change as you type and use the same sum as the invoice.
- **Approval.** A proposal needs an administrator when the discount or value is above the limits, the terms were changed, the standard terms have not been checked by a lawyer, or the price is below the approved price. Every limit starts at zero, so nothing goes out unchecked by accident. A change after approval needs approval again.
- **Client page.** A private link to read, ask questions, accept or say no. It works on a phone and needs no account.
- **Signing.** Typed name, job title and consent. The client signs exactly the version on their screen. An older version is refused. The signed PDF is stored with a fingerprint and is never made again.
- **Invoices.** Made from the payment stages when a proposal is signed: on acceptance, on a date, monthly, or when we decide. "Tax invoice" and VAT appear only when a VAT number is filled in. Numbers have no gaps.
- **Payments.** Paystack's own page, or bank transfer with proof. Online money counts only after Paystack confirms the amount, currency and reference to our own question. A bank proof counts only after a person checks the bank.
- **Corrections.** Credit notes, recorded refunds and write-offs, each with a reason. PostgreSQL refuses changes to signed proposals, sent invoices, received money and credit notes.
- **Accounting.** Every entry waits in a list and is downloaded once as a file.
- **Ready for commission.** `MoneyCleared` and `MoneyReturned` are sent once for each payment or refund. Sprint 9 uses them, so nobody earns before a client has paid.

## Leaders, their gaps and our answer

| Leader | What they do well | Gap for a South African consultancy | Ours |
| --- | --- | --- | --- |
| PandaDoc | Editor, templates, approval routing, signing and tracking in one place. Payments inside the document through Stripe, Square and Authorize.net (Software Advice) | No Paystack in that list. The invoice and VAT records live in another system | Proposal, signature, tax invoice, payment and receipt in one flow, in rand |
| HubSpot | Quotes with approvals, signing, identity checks and quote tracking | Its help pages list South Africa among the countries where its Stripe payments do not work. HubSpot payments covers the US, UK and Canada. Signatures are limited each month | Local payment, no signature limit, bank proof handled properly |

**Where they are still ahead:** drag and drop design, a large template library, optional extras a client can choose, and a code sent to the signer to confirm who they are. Advice: add a code for high-value proposals after launch if clients ask.

## Our own rating

These are our own scores, not scores from users.

| | Ease of use | Against the leaders | Why |
| --- | --- | --- | --- |
| Writing a proposal | 9 | 9 | Filled in from the service. Reasons for approval are in plain words |
| Client proposal and signing | 9.5 | 9 | One page, no account, signed copy by email |
| Invoice and payment page | 9.5 | 9.5 | Rand, Paystack, bank details, fraud warning, proof |
| Money in HQ | 9 | 9 | What to check comes first |

Fixed to get there: percentages were hidden in a narrow box, a price table was split across two PDF pages, the accounting table pushed the page wide on a phone, long lines were cut off on a phone, and a client whose proof is being checked is no longer invited to pay again.

## Checks

- 174 server tests and 12 screen tests pass. 21 server tests are new.
- Static checks and code style: no errors.
- Browser walk-through at 1440 and 360 px: no errors, no sideways scrolling, every control labelled.

## Not finished or not tested

- **No real payment has been made.** Paystack was tested with made-up answers only. It needs a test account and a public address for its notices.
- FR-09.7 is partly done. The direct link to an accounting program waits for the choice of program (D13).
- Refunds are recorded here but sent from the bank or Paystack by a person.
- The standard terms are our draft. A South African lawyer must check them.
- Uploaded proofs are limited by type and size. Virus scanning comes with the server.
- No real email has been sent.
