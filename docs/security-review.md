# Security review, 1 January 2027

We reviewed our own code on a local copy. **This is not the independent test that SEC-10 asks for.** Someone else must do that before launch.

## Found and fixed in this sprint

| What | Why it matters | Now |
|---|---|---|
| Behind a front server, every visitor had the same address | One person could use up everyone's sign-in and form limits | We trust only named front servers, and a test checks it |
| Refused pages were blocked but not written down | Nobody could see someone trying doors | History shows who, which page and when |
| No wait after a change of bank details | A stolen account could send a payout to a thief | 3 days by default. HQ can change it |
| Files were checked by type and size only | A client could pass on a virus | Every file goes through ClamAV. On a live copy, no scanner means no upload |
| Links in emails could follow the address in the request | A made-up address could catch a password reset | On a live copy, links always use our own address |
| Ten wrong passwords in an hour raised no alert | A slow attack stayed unseen | History and Health show it |

## Added in sprint 13: other systems

- Each system has its own key with chosen rights and an end date. We keep only a scrambled form of it.
- No key can change money, approvals, commission or settings. The only thing a key can add is a lead.
- Messages to other systems hold references and nothing personal. They are signed, go over https only and never to a private network. The address is checked again before each message.
- Other websites cannot use a key from a browser page.
- Finance can look at clients and cannot change them. A test tries each change.

## Checked and in order

- Every HQ page needs a named permission, and a test fails if a new page has none.
- People see only their own company, work, earnings and talks. Tests try other people's numbers in the address.
- Staff, partners and agents need two-step sign-in. Bank details need it for everyone, with the password.
- Passwords need 12 characters, and on a live copy known leaked ones are refused.
- All forms carry a code against forged requests. Only three addresses are open: Paystack and WhatsApp, which sign their messages, and the stop button in emails.
- Text from people is never shown as page code. The browser may run only our own scripts.
- Saved keys, bank details, two-step secrets and sessions are encrypted.
- Calendar links can only open Google and Microsoft. The mail test cannot reach private addresses.
- Spreadsheets cannot run formulas that someone typed into a name.
- PostgreSQL itself refuses changes to history, signed papers, received money and the record of permission.
- Claude gets names and numbers as codes, and lead notes only if HQ allows it.

## Still open

- An independent test on the real server.
- The disk, the network and the front server, which depend on the hosting.
- Two-step sign-in is offered to clients and sharers, and required only before bank details. Xsulting decides if it should be required for all.
