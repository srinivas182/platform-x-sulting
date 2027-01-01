# Sprint 5: clients, leads and one timeline

Status: built and tested. Not deployed, because no server has been provided yet.

## What people can do now

- **Nothing is typed twice.** Every message, free check and booked call becomes one person, one company and one open lead.
- **Sales** sees leads on a board or a list, drags them between stages, and always sees the next step.
- **Each lead shows its whole story:** messages, check results, calls, notes, files and changes, newest first.
- **Each score says why,** and what to find out next.
- **Today** lists who is waiting, late steps first after hot leads. The menu shows the number.
- **Administrators** import contacts from a CSV file and download copies.

## Rules the platform enforces

- A hot lead with no reply alerts its owner after one working hour, and administrators after four. Nights, weekends and public holidays do not count. Each alert goes once and holds no names.
- Only the person can agree to marketing. An import, a merge or a changed email never gives permission.
- A gov.za address is always public sector, so no referral reward can apply.
- A merge deletes nothing and can be undone. The public sector mark is never lost in a merge.
- A lost lead needs a reason.
- Files are private, limited to safe types and 10 MB. Malware scanning comes with the server.
- Every download and import is written in history. Cells that look like formulas are made safe.

## How the score works

| Signal | Points |
| --- | --- |
| Free check: below 40, 40 to 69, 70 or more | 30, 20, 5 |
| Call attended, booked, missed | 25, 20, 5 |
| Company of 20 to 249 people, 250 or more, 6 to 19, 1 to 5 | 20, 15, 10, 5 |
| Asked us to get in touch | 10 |
| Came back to us | 10 |
| Sector known | 5 |
| Opened the result several times | 5 |

Hot starts at 60 and warm at 35. **These points are our starting point, not proven yet.** Review them once there are real clients.

## Leaders, gaps and our choice

| Leader | What they do well | Gap we use | Ours |
| --- | --- | --- | --- |
| HubSpot | Complete client record and scoring | Score history and tools need Professional or Enterprise | Every score explained, for everyone |
| Pipedrive | The clearest sales board | A merge cannot be undone | Merge and undo |

## Our own rating

These are our ratings, not results from user testing.

| Part | Ease of use | Against leaders | Fixed to get there |
| --- | --- | --- | --- |
| Lead board and list | 9.5 | 9 | Filters took three rows on phones |
| Lead page | 9.5 | 9.5 | Check name repeated; rand without commas |
| Companies and people | 9 | 9 | None below 9 |
| Duplicates | 9.5 | 9.5 | None below 9 |
| Import and download | 9 | 9 | None below 9 |

Left for later: emails sent and received inside the timeline come with campaigns, and deleting a person on request comes with the privacy tools in Sprint 12.

## Checks

- 153 server tests and 9 browser-logic tests. Strict analysis has no errors.
- Browser walk-through at 1440 px and 360 px: drag and drop, next steps, files, merge and undo, and an import check.
