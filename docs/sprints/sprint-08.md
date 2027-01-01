# Sprint 8: share library and Share and Earn

Covers FR-05.1 to FR-05.7, FR-06.1 to FR-06.3, FR-06.5 to FR-06.7 and FR-06.9. Status: built and tested on a local copy. Not deployed, because no server has been supplied.

## What was built

- **Share library:** 25 starting cards, two for each service and three for sectors. Each has a picture in three shapes and words for WhatsApp, LinkedIn, Facebook, X, Instagram and email. All are drafts until HQ approves them.
- **Locked design:** the logo, letters, corners and words are fixed. Only the sharer's first name, link and code are added.
- **Three taps:** open the page, tap a card, tap WhatsApp. On a phone, the phone's own share menu opens with the picture and the words. Copy link, copy words and download are always there.
- **Preview pictures:** a pasted link shows the card, because the shared address is a real page with that picture.
- **Everyone has a link:** each lead and customer gets one automatically. They ask for their private page by email, or staff send it.
- **Referrals:** each new person is connected to the card and the person who shared it. The sharer sees a number and a stage, never a name.
- **HQ checks:** referrals of oneself, one's own company, someone we already knew, or someone referred by another person wait for a decision.
- **Two questions** are asked when a referral becomes a client: do you work there, and is it a public body?
- **Terms:** published in versions with the name of the lawyer. A published version can never change, and a new version must be agreed to again.

## Rules the platform enforces

- Nobody can earn until every rate is approved, terms are published and the person has agreed to them. Until then no rate is shown anywhere.
- One level only. There is no record of who recruited whom.
- No reward for claims, law, funding, public bodies or staff. This is worked out fresh each time.
- Someone who may earn always says so, in the words they send and at the top of the page their friend opens.
- No tracking cookie. A visitor is remembered for longer only when they press "Remember this".
- We count opens as totals. Nothing about the visitor is stored.
- The page to ask for a link gives the same answer for every address, so nobody can test who we know.
- Share and Earn is never on price, proposal or payment pages. A client sees it only on their portal home, or after good feedback with nothing left to pay.

## Leaders, their gaps and our answer

| Leader | What they do well | Gap we use | Ours |
| --- | --- | --- | --- |
| Hootsuite Amplify, Sociabble, EveryoneSocial | A library of approved posts for staff | Made for employees, not for clients and leads | The same library for staff, clients and leads |
| PartnerStack | Referral tracking with a 90-day cookie and monthly payouts | Depends on a cookie | Works without one, and asks before it remembers |
| Rewardful | Simple set-up and self-referral checks | Depends on online billing tools such as Stripe and Paddle | Follows our own invoices, including bank transfers |
| ReferralCandy | Blocks self-referrals and flags odd patterns | Made for online shops | A person decides, with the reason kept |

**Where they are still ahead:** posting straight into social accounts, post scheduling and ranking lists. Advice: leave posting to the person. It keeps the message personal and needs no access to their accounts.

## Our own rating

These are our own scores, not scores from users.

| | Ease of use | Against the leaders | Why |
| --- | --- | --- | --- |
| Sharing a card | 9.5 | 9.5 | Three taps, words and picture ready |
| Library in HQ | 9 | 9 | See every card, then approve together or one by one |
| Referrals | 9 | 9.5 | Plain reasons and a private number for each |
| Visitor page | 9.5 | 9.5 | Straight into the check, honest about who may be paid |

Fixed to get there: words touched the corners of the picture, one word was left alone on a line, the logo for light backgrounds had rough edges, and some ready messages claimed to know things about the friend.

## Checks

- 210 server tests and 15 screen tests pass. 19 server tests are new.
- Static checks and code style: no errors.
- Browser walk-through as staff, sharer and visitor at 1440 and 360 px: no errors, no sideways scrolling, every control labelled.

## Not finished or not tested

- FR-06.4 (earnings) and FR-06.8 (payout details) come in Sprint 9, with commission and payouts. The earnings box is empty until then.
- Shared bank details are also checked in Sprint 9, because nobody has given any yet.
- Previews inside WhatsApp, LinkedIn and Facebook need a public address, so they are not tested in the real apps. The phone share menu is not tested on a real phone.
- The 90-day period is counted to the day the new person contacts us. Xsulting should confirm this.
- The light logo was made clean from the dark one. An original vector file would be better.
- The terms and the cards are our drafts.
