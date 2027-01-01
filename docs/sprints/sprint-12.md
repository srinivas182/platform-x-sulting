# Sprint 12: ready to launch

Ready means: built and tested on our own machines. **Nothing is deployed.** What is still missing is in `docs/launch-checklist.md`.

## What leaders do, and where they stop

| Area | Leaders | Gap | Ours |
|---|---|---|---|
| Delete a person | HubSpot deletes for good and blocks the address from imports | Its help page says a complete purge can take up to 30 days, and staff start it by hand from a contact | The person asks on the website and confirms by email. HQ sees what goes, what stays and why, and it happens at once. Imports are blocked too |
| Due day | Left to the company | South African rules give 30 days to answer | Each request shows the days left |
| Health | Status pages talk about the vendor's servers | They do not say if your own reminders and emails work | One page in plain words, with what to do |
| Leaving | Exports list by list | Files and history often stay behind | One zip with content, customers, work, money, history and files |

## What we built

- **Privacy requests:** see, correct, delete or object. A private page with the answer, and a PDF or data file for seven days.
- **Record of permission:** each yes and no with who, when and how. PostgreSQL refuses changes.
- **Old contacts** can be deleted by themselves after a time HQ chooses. Off until a lawyer names the time.
- **Health** with alerts by email, stuck work that can start again, errors and slow pages.
- **Take your data with you.**
- **Virus check** on every uploaded file.
- **Waiting time** after a change of bank details, 3 days by default.
- **Sample report** for each free check, made by the same engine.
- **Guides** for all nine roles, inside the platform.
- **For the server:** image, full setup, release with an automatic way back, backup, restore, plan for a data leak, acceptance list and launch checklist.

## Faults we found in our own earlier work

- The settings screen showed only three groups. Nobody could switch on the website assistant, or change marketing and report settings. Fixed, with a test.
- The sample report on each service was promised and missing. Built.
- There was no waiting time after a change of bank details. Built.
- Behind a front server, all visitors would have shared one limit. Fixed.
- Refused pages were not written down. Fixed.
- A payment from a client without an email address caused a hidden error. Fixed.
- Reports took 5 to 11 seconds with 20,000 clients. Now under half a second. A test compares the quick sums with the records.

## Started for real, once

GitHub now builds the image and starts the website, worker, clock, renderer, front server, database and cache before every merge. It opens a page, makes a backup, and installs a broken version on purpose to see that the release goes back by itself. The first tries found five faults in our server files. All are fixed. The virus scanner and the copy of backups to a second place are not part of this check.

## Measured

| | Goal | Result here |
|---|---|---|
| Main HQ screens with 20,000 clients | 95% within 1 second | All within 0.6 seconds |
| Main content on a slow phone, six public pages | 2.5 seconds | 2.0 to 2.5 seconds |
| Accessibility score of those pages (Lighthouse) | | 100 of 100 |
| Pages a second on a 2-processor machine | 2,000 visitors at once | 49. Not a pass: repeat on the real server |
| Restore after a crash | 4 hours, 15 minutes lost at most | It worked and stopped just before a planned mistake. Repeat on the real server |

These are laboratory numbers from one machine, not from real visitors.

## Checks

- 365 server tests, 34 of them new, and 17 for the screens.
- Every role opened every page in its own menu at 1440 and 360 px.
- The virus check was tested with a stand-in, because the real scanner could not be installed here.
- Email, WhatsApp, Paystack, Claude and calendars were never used for real.

## Our own rating

| | Ease of use | Against leaders |
|---|---|---|
| Privacy requests | 9.3 | 9.2 |
| Health | 9.2 | 9.1 |
| Guides | 9.0 | 9.0 |

These are our own scores. Nobody at the company has used it yet.

## Still open

- The documented API for outside systems, promised in section 7 of the requirements, is not built. Nothing needs it on launch day.
- Finance cannot open client records, while the role table says it may look. Xsulting decides.
- Everything in the launch checklist.
