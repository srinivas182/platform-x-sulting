# Sprint 10: campaigns and workflows

## What leaders do, and where they stop

| Area | Leaders | Gap | Ours |
|---|---|---|---|
| Approval | HubSpot can ask for approval of a marketing email | Its help page lists approval settings under the Enterprise plan | Built in. At the start every campaign needs an administrator |
| Permission | HubSpot blocks people who unsubscribed | Teams still keep several lists in step by hand | One yes for email and one for WhatsApp, given by the person only. Checked when people are counted and again just before sending |
| Stop on reply | ActiveCampaign staff said in 2025 that there is no built-in switch and suggested extra steps | People who answered can still get the next message | On by default: a reply, a booked call or a closed lead ends the workflow |
| Results | Opens and clicks come first | Opens are unreliable, because mail programs load messages by themselves | We show clicks, checks, calls, clients and money received. No open tracking |
| Two versions | The higher number often counts as the winner | Small lists make luck look like a result | A winner is named only from 100 people each and when luck is unlikely |

## What we built

- **Campaigns:** 25 ready drafts (launch, follow-up, each service, each sector), audience by stage, service and sector, live count with the reasons people are left out, real preview, test to yourself, approval, planned time, stop button, and results up to money received.
- **WhatsApp:** only templates Meta approved, read from the account. Delivery notices and replies come back. A reply of STOP ends permission.
- **Stop link:** one press, no sign-in. Gmail-style stop buttons work too. Opening the page alone changes nothing, because mail filters open links.
- **Workflows:** "When this happens, if this is true, do this". Eleven starts, ten kinds of step, eight ready ones. Test with an invented or a real lead without changing anything. History per lead, three new tries after a failure, and limits that stop loops.
- **Draft from words:** Claude writes a draft when it is connected. Only the typed description is sent. Without it, the closest ready workflow is chosen.
- **Story:** every email we send to a client shows on their story by subject.
- **Next service:** near the end of client work, two services that often help next, with the reason. A person opens the lead. Nothing is sent.

## Rules worth knowing

- Automatic messages go out Monday to Friday 08:00 to 20:00 and Saturday 09:00 to 13:00, never on Sundays or public holidays. These follow the contact times in the Consumer Protection Act notice.
- At most four marketing messages a person in 30 days. HQ can change it.
- A workflow cannot touch prices, proposals, invoices, commission or payouts, and cannot win or lose a lead. Those steps do not exist.
- A message that may already have left is never sent a second time.
- Undoing a merge never gives a permission back.

## Checks

- Server tests: 41 new ones. Email and WhatsApp were tested with made-up answers only. Nothing real was sent, and Claude was not really called.
- Every screen was opened at 1440 and 360 px with the accessibility check.

## Our own rating

| | Ease of use | Against leaders |
|---|---|---|
| Campaigns | 9.2 | 9.0 |
| Workflows | 9.1 | 9.0 |
| Stop page | 9.5 | 9.3 |

These are our own scores. Nobody from marketing has used it yet. Large platforms still offer things we left out on purpose, such as branches inside a workflow and a picture editor for emails.

## Still open

- No server yet, so nothing is deployed.
- Real email and WhatsApp accounts are needed before the first real test.
- A lawyer should check the two permission texts and the rule for messages about a person's own request.
- All 25 campaign drafts and 8 workflows need Xsulting's approval.
- Emails that clients send to staff are not read automatically. Staff note them on the story.
