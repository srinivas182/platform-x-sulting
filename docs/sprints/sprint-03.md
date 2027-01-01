# Sprint 3: free checks, scoring and results

Status: built and tested. Not deployed, because no server has been provided yet.

## What people can do now

- **Visitors** answer one question at a time, see a score across price, risk, value, cost and scale, and get one action for this week. They see all of it before giving a name.
- They can then ask for a two-page branded PDF, ask for a call, or invite someone to the same check. An invitation never shows their score.
- **Specialists** write questions, points, advice and the rand estimate in HQ, try the draft, and approve it.
- **Marketing** sees how many people start, finish and ask for the report, and where they stop.
- **Sales** opens the full result from the enquiry.

Two checks are ready for a specialist to review: Profit Leak Finder and Project Health Check.

## Rules the platform enforces

- No check is public until its scoring is approved and its service is live.
- PostgreSQL itself refuses to change an approved version. Old results and reports keep the version they used.
- Points and weights stay on the server.
- A rand range shows only when the person gave the numbers, and always with its assumptions.
- Answers without a name are deleted after 90 days.

## How the score works

Each answer has 0 to 100 points. An area's score is the average of its answers. The total is the weighted average of the five areas. The lowest area is the biggest gap.

Project cost uses two standard formulas: budget x (spent - finished), and budget x (spent / finished - 1).

**The questions, points and weights are our drafts.** They are not research findings. Xsulting's specialist must approve them.

## Leaders, gaps and our choice

| Leader | What they do well | Gap we use | Ours |
| --- | --- | --- | --- |
| ScoreApp | Purpose-built scorecards with results pages and PDF reports | PDF reports come with its Business plan; sign-up can sit before the result | PDF included; the result always comes first |
| Typeform | Calm, one question at a time, shows where people leave | Scorecards need extra building | Same calm flow, with scoring and advice built in |

## Our own rating

These are our ratings, not results from user testing.

| Part | Ease of use | Against leaders | Fixed to get there |
| --- | --- | --- | --- |
| Taking a check | 9.5 | 9.5 | Minutes shown now agree; full-width Start on phones |
| Result page | 9.5 | 9.5 | None below 9 |
| PDF report | 9 | 9 | Cut from three pages to two; bars lined up with labels |
| Check editor | 9 | 9 | Answer type was cut off |
| Results in HQ | 9 | 9 | None below 9 |

Fault found and fixed: rebuilding the database failed because the version lock already existed.

## Checks

- 98 server tests, including scores worked out by hand, and 6 browser-logic tests. Strict analysis has no errors.
- Browser walk-through at 1440 px and 360 px, including returning to a half-finished check and downloading the PDF, with no console errors.
- Not tested yet: a real email delivery. That needs Xsulting's email account.

## For the server

Run `php artisan schedule:run` every minute, so unclaimed answers are deleted.
