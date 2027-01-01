# Sprint 13: other systems, and what we advised

Done after the user said yes to both questions on 2 January 2027.

## What leaders do, and where they stop

| Area | Leaders | Gap | Ours |
|---|---|---|---|
| Keys | HubSpot gives each private app its own token and rights | Its help shows that a token can be looked up again later | A key is shown once, and it always has an end date |
| Messages | Many send the full record | Names and numbers land in logs and wrong places | References only. The other system reads details with its own rights |
| Checking a message | Each company invented its own way | A developer writes new code each time | The open Standard Webhooks rules, with ready libraries |
| Deleted people | Often left to each system | A copy stays behind | `person.deleted` tells every connected system |
| Description | A website with documents | It can differ from the real thing | A test fails when the description and the answers differ |

## What we built

- **API, version 1:** read leads, people, companies and invoices, and add leads. With a formal description and a guide.
- **Outside systems in HQ:** keys, messages, what was sent, try again, pause.
- **Messages:** six events. What fails is tried for about 35 hours. Then it stops, and Health and an email tell the administrator.
- **Finance sees clients** and leads, and cannot change them.
- **Quicker public pages:** a finished page is kept for 30 seconds, and a change in HQ shows at once.
- **The real virus scanner** now runs in the check before each merge, with the test virus that every scanner knows.
- **Privacy requests** read better on a phone.

## Checks

- Server tests: 21 new ones, 386 in total.
- The signature matches the published example of the open rules.
- Every role opened every page in its own menu at 1440 and 360 px.
- Public pages under load, same machine and same method: 63 a second before, 97 after. Visits from a campaign link are still made fresh.
- No real outside system was connected yet.

## Our own rating

| | Ease of use | Against leaders |
|---|---|---|
| Outside systems | 9.1 | 9.0 |
| Guide for developers | 9.2 | 9.1 |

These are our own scores. Leaders still have ready connections to hundreds of programs, and we have none. An accounting program needs its own connection once Xsulting chooses one.

## Still open

Everything in `docs/launch-checklist.md`.
