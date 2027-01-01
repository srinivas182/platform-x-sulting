# Acceptance scenarios

Each scenario has an automatic test that runs before every change goes live. Xsulting still has to try them by hand, because a test cannot say if something is easy.

| No. | Scenario | Automatic test | State |
|---|---|---|---|
| A1 | A shared card leads to a result before contact details, and the lead shows the card and sharer | SharingTest: a lead shows the card and the person who shared it; ChecksTest: a visitor sees the result first | Ready |
| A2 | An enquiry is safe when the mail service fails | AcceptanceTest: A2. The worker tries three times, then Health shows it | Ready |
| A3 | A booking from a result reaches both calendars with the result | BookingTest: a visitor books, and both people get a calendar file | Partly. The result is in HQ and not in the calendar file, to keep it private. Real calendars need your account |
| A4 | A marketer makes, previews, schedules and restores a page | WebsiteTest: four tests | Ready |
| A5 | No service goes live without approved scoring | WebsiteTest: a service goes live only when every check passes | Ready |
| A6 | No commission before the client pays | CommissionTest: nothing is earned before the client has paid | Ready |
| A7 | Only the paid stage earns | CommissionTest: payments in parts | Ready |
| A8 | Nobody approves their own payout | CommissionTest: the person who prepared a payout can never approve it | Ready |
| A9 | A refund after payout comes off later earnings | CommissionTest: a refund after payout | Ready |
| A10 | An affiliate cannot open a client document, and the try is recorded | AcceptanceTest: A10 | Ready |
| A11 | Someone who opted out is left out, with the reason | CampaignTest: only people who agreed get a campaign | Ready |
| A12 | The assistant shows nothing outside a person’s role | AssistantTest: the assistant never knows more than the person who asks | Ready |
| A13 | Value becomes realised when the client confirms it | EngagementTest: value is realised only when the main client contact confirms | Ready |
| A14 | A partner’s access ends with the work | EngagementTest: a partner sees only their part | Ready |
| A15 | Each service has a page, check, sample report, price, next step and card | AcceptanceTest: A15, with invented approvals | Ready. Needs the real approvals |
| A16 | Everything works without Claude | AcceptanceTest: A16 | Ready |
| A17 | No earning message on service, check and booking pages | AcceptanceTest: A17 | Ready |
| A18 | A developer reaches a check or a call in two taps | AcceptanceTest: A18 | Ready |
| A19 | A partner disappears when permission ends | WebsiteTest and AssistantTest | Ready |
| A20 | An article without sources cannot be published | WebsiteTest: an article needs an author and sources | Ready |
