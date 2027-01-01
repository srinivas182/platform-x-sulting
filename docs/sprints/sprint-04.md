# Sprint 4: eleven checks and booking

Status: built and tested. Not deployed, because no server has been provided yet.

## What people can do now

- **Visitors** choose from eleven free checks, then book a free 30-minute call by phone or video. They see only days with open times, and their own time too if they are not in South Africa. They can move or cancel without an account.
- Anyone who has finished a check does not repeat themselves. The person they speak to has the result.
- **Staff** set weekly times, days away, languages, services, sectors, notice, breaks and a daily limit. They can link Google Calendar or Outlook.
- **After a call**, staff record what happens next. A missed call sends one friendly invitation to rebook.

## Rules the platform enforces

- PostgreSQL itself refuses two calls for one person at the same time.
- South African public holidays are closed automatically, including the Monday after a Sunday holiday.
- Calls are shared fairly between people who fit the service, language and way to meet.
- If a linked calendar cannot be read for 24 hours, that person closes for bookings and HQ is told.
- We store busy times only, never titles or guests. The link is encrypted and may point only at Google or Microsoft.
- Contact details are never shown on a page opened by link.

## Leaders, gaps and our choice

| Leader | What they do well | Gap we use | Ours |
| --- | --- | --- | --- |
| Calendly | Fast, clear booking | Sharing calls between a team needs the Teams plan | Included |
| HubSpot | Booking tied to the customer record | A person whose calendar disconnects is treated as always free | That person closes until it is fixed |

## Limits to know about

- The calendar link reads busy times. It does not write to the calendar. Staff get a calendar file by email instead. Direct two-way connection needs Xsulting's own Google or Microsoft account.
- Google can take some hours to pass on a change through this link.
- WhatsApp reminders come with campaigns in Sprint 10. Reminders are by email for now.

**The questions, points and weights in all eleven checks are our drafts.** A specialist must approve each one. The saving percentages are examples, and the result says so.

## Our own rating

These are our ratings, not results from user testing.

| Part | Ease of use | Against leaders | Fixed to get there |
| --- | --- | --- | --- |
| Booking a call | 9.5 | 9 | Own time wrapped in every slot |
| Moving or cancelling | 9.5 | 9.5 | None below 9 |
| Eleven checks | 9 | 9.5 | Long list on phones; minutes did not match |
| Meeting times | 9 | 9 | Save was out of reach on phones |
| Meetings in HQ | 9 | 9 | Page failed to open for everyone; a test now guards every HQ screen |

## Checks

- 131 server tests and 9 browser-logic tests. Strict analysis has no errors.
- Browser walk-through at 1440 px and 360 px, including a visitor in another time zone.
- Not tested yet: real email delivery, and a real Google or Outlook link.
