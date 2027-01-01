# Sprint 11: assistant and reports

## What leaders do, and where they stop

| Area | Leaders | Gap | Ours |
|---|---|---|---|
| Answers on the website | Intercom Fin answers from approved articles, documents and public pages, and passes to a person when it cannot | A business still has to keep a separate help library up to date | It reads the live pages, services, checks and approved answers we already have. When a page comes down, its text leaves the answers at once |
| Fixed answers | Intercom lets a written answer come before an AI answer | Someone has to notice which answer is missing | Weak answers wait in a list. One button turns a question into an approved answer |
| Risky questions | Left to written guidance for the AI | Guidance can fail | Plain rules answer first on law, tax, claims, prices, promises and other people's data. The AI never sees those questions |
| Helper for staff | Most CRMs now sell one | Names and notes can leave the company | Names and numbers leave as codes. Notes stay here unless HQ allows it. It sees only what the person asking may open |
| Income by source | HubSpot's help page lists revenue attribution under Marketing Hub Enterprise | Smaller plans stop at leads | Service, sector, source, campaign, card, sharer and agent, up to money received |
| Trust in numbers | Dashboards show a figure | Few people know how it was made | Every number says how it is worked out and opens its records, and a test checks that they add up |

## What we built

- **Website assistant:** says it is an assistant, answers with the page it used, suggests a check, offers a call or a person, and asks if it helped. Off until HQ switches it on. It loads only when someone opens it.
- **Ask, for staff:** finds records, lists who needs a call, summarises a lead, prepares a task or a message. Each answer links to its records.
- **Assistant page for HQ:** weak answers, our own answers with approval, and talks.
- **Reports:** founder, sales, marketing, finance and client work, for five lengths of time, each compared with the time before. The path from visit to payment, a monthly chart with a table, and what works best.
- **Gross margin:** income less recorded costs and commission. It says how many pieces of work have no cost yet.
- **Sector insights:** open at 10 companies. HQ can change it, but never below 5.
- **Files:** PDF, spreadsheet, and a PDF by email each week or month with totals only.
- **Visits:** counted as totals for each day and page. No cookies for it, and no address or person is kept.

## Rules worth knowing

- Without Claude, or when Claude fails, both assistants still work with plain rules.
- An answer from Claude is thrown away if it has no source, an amount that is not in its source, a promise or an outside link.
- The assistant changes nothing. A person presses "Yes, add it", or sends the message from their own program.
- Email addresses and long numbers are hidden before a talk is stored. Talks are deleted after 90 days.
- Yearly value and one-time value are never added together. An estimate is never added to a confirmed result.
- Money paid back without a credit note counts as owed again, the same as on the invoice screen.

## Checks

- Server tests: 46 new ones, 331 in total. They include sums checked by hand and look-ups each role must not see.
- They also caught a mistake of ours: the new PDF had replaced the template of the free check report. It was put back before the merge.
- "One working day" counted from a holiday or weekend is now the next working day. Before, it was the one after.
- Every screen was opened at 1440 and 360 px with the accessibility check.
- Claude was tested with made-up answers only. Nobody has measured how good its real answers are.

## Our own rating

| | Ease of use | Against leaders |
|---|---|---|
| Website assistant | 9.2 | 9.0 |
| Ask | 9.1 | 9.0 |
| Reports | 9.2 | 9.1 |

These are our own scores, before anyone at the company has used it. Leaders still offer things we left out: other languages, answers by voice or inside WhatsApp, and reports that people build themselves.

## Still open

- No server yet, so nothing is deployed.
- A Claude key is needed before the first real test. Until then the assistant quotes the best text.
- Without Claude it matches words, so a question in unusual words may go to a person.
- HQ should write and approve answers to the questions clients ask most.
