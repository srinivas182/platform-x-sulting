# Sprints 0 and 1: foundation and HQ control

Done 1 January 2027.

| Part | Delivered |
|---|---|
| 0A Project | Laravel 13, React 19, PostgreSQL, Redis, server rendering, Docker image, automatic checks |
| 0B Design kit | Brand colours and type, logo brackets, buttons, fields, dialogs, messages, phone menu |
| 1A Sign-in | Invitation only, two-step sign-in required for staff, recovery codes, limits on guesses |
| 1B People | Nine roles, access table, suspend and restore, last-administrator protection |
| 1C Settings | Company identity in one place; commission terms with start date, reason and approval; rand example |
| 1D Integrations | Email, WhatsApp, Paystack and Claude connected and tested from one screen; keys encrypted |
| 1E History | Plain-language record that PostgreSQL itself refuses to change or delete; search and download |
| 1F Today | Launch checklist worked out from real records, with one next step; quick find (Ctrl K) |

## Leader review

| Leader | Does well | Gap for a small firm | Ours |
|---|---|---|---|
| HubSpot | Clear central log with filters and export | Full categories need the Enterprise plan; main view covers 30 days | Every action, kept for good, for every administrator |
| Salesforce | Very deep field history | Long retention is a paid add-on read through an API | Plain sentences on one screen |
| PartnerStack | Good commission review, hold and decline | Separate product from the CRM | Same system as clients and payments |
| Awin | Commission rates can be scheduled | Built for large retail programmes | Start date, reason and a live rand example |

## Rating (our own, not yet tested by users)

| Part | Ease of use | Against leaders |
|---|---|---|
| Sign-in and two-step | 9.5 | 9 |
| People and access | 9.5 | 9 |
| Settings and terms | 9.5 | 9.5 |
| Integrations | 9 | 9 |
| History | 9.5 | 9.5 |
| Today | 9 | 9 |

Faults found and fixed during testing: new accounts missed default values; approving an unchanged rate asked for a reason; unknown addresses showed a blank page.

Later: passkeys, custom roles, calendar and accounting connections (with the sprints that use them).
