# Sprint 7: client work, client portal, partners and value

Covers FR-10.1 to FR-10.9. Status: built and tested on a local copy. Not deployed, because no server has been supplied.

## What was built

- **Client work opens by itself** when a client signs. It starts with a plan for its service, which HQ can change under Work plans.
- **Seven steps:** set up, Diagnose, Disrupt, Design, Deploy, Drive, closed. The work moves on only when milestones and client approvals are finished. Going back needs a reason.
- **Plan:** tasks, milestones, client approvals, decisions, risks and issues, each with a person and a date.
- **Findings need a second person.** The writer cannot review their own finding. Taking one back means it must be reviewed again.
- **Value tracker:** each amount has a starting figure, a method and an owner. The client approves it, we record the result with proof, and the client confirms it. Only then is it realised. Yearly and one-time amounts are never added together.
- **Client portal:** what happens next, what waits for them, plan, value, documents, invoices and messages. "See what the client sees" shows staff the same page.
- **Main contact:** only this person approves steps, confirms value and sees invoices.
- **Partners** see their own tasks, documents shown to them and a private conversation with the team. They need a signed agreement and two-step sign-in. Access ends on the last day, when the work closes, when the agreement is removed, or by hand.
- **Feedback** is asked after Diagnose and after Drive. A case study is a separate question, allowed only after good feedback and a confirmed result.
- **Consultants** see only work they are on, and can help to write a proposal when sales asks them. They cannot send it.

## Rules the platform enforces

- PostgreSQL refuses realised value that no client confirmed, and refuses any change after that.
- A client must confirm the same amount they saw. If it changed, they are asked to look again.
- Work that is not yours looks as if it does not exist.
- Emails say only that something is waiting. The details stay behind the sign-in.
- A partner's name is never shown to a client by the platform.
- Work cannot close without confirmed value, unless someone writes why.

## Leaders, their gaps and our answer

| Leader | What they do well | Gap we use | Ours |
| --- | --- | --- | --- |
| Accelo | One portal with quotes, progress, approvals, requests and payments | Its feature pages do not mention client-confirmed results | Value in rand that only the client can confirm |
| Kantata | Strong planning, resourcing and forecasting for larger firms | Built for firms of 50 to 5,000 people or more, so heavy for a small team | One page for each job, ready with a plan |
| Benefits tools such as Profit.co and Saviom | Targets and tracking of benefits | Made for a company's own projects, not for an adviser and its client | The client and the adviser work on the same record |

**Where they are still ahead:** time sheets, resource planning, Gantt charts and comments inside files. Advice: add time sheets only if Xsulting starts to charge by the hour.

## Our own rating

These are our own scores, not scores from users.

| | Ease of use | Against the leaders | Why |
| --- | --- | --- | --- |
| Client portal | 9.5 | 9.5 | One sentence says what happens next, and one list says what to do |
| Value tracker | 9 | 9.5 | Facts beside every number, confirmed by the client |
| Client work in HQ | 9 | 9 | Shows what blocks the next step |
| Partner page | 9.5 | 9 | One page with only their part |

Fixed to get there: the work list added yearly and one-time value together, closed plan sections did not look as if they open, and several yellow buttons competed on the client page.

## Checks

- 191 server tests and 12 screen tests pass. 17 server tests are new.
- Static checks and code style: no errors.
- Browser walk-through as staff, client and partner at 1440 and 360 px: no errors, no sideways scrolling, every control labelled.

## Not finished or not tested

- No real email has been sent, so invitations are tested only in this copy.
- Virus scanning of files comes with the server. Until then files are limited by type and size.
- Two-step sign-in is offered to clients, not forced. Xsulting can decide to require it.
- The work plans are our drafts. Each service lead should check theirs.
- A suggestion for the next useful service at the end of the work comes with workflows in Sprint 10.
