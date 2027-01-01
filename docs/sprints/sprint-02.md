# Sprint 2: website, page editor, services and sectors

Status: built and tested. Not deployed, because no server has been provided yet.

## What people can do now

- **Visitors** use a working profit calculator, find their problem, read 11 services and nine sectors, and send an enquiry. Construction has a full page by project stage.
- **Marketing** changes any page by typing beside the real page, on phone, tablet or desktop size, and asks for a review.
- **Administrators** publish now or at a set time, and bring back any earlier version.
- **Sales** sees every enquiry, where it came from and whether the person agreed to marketing.

## Rules the platform enforces

- A service stays hidden until it has a named lead, an approved price and time, approved scoring, a complete page and, where needed, a signed partner. If one of these falls away, it comes down.
- A changed price is hidden until it is approved again.
- A partner is named only with a signed agreement and their permission.
- An article needs an author and sources. A client story needs the client's written approval.
- Nobody can overwrite a colleague's newer work.
- An enquiry is saved before any email is sent, and the email holds no personal details.
- No tracking cookies.

## Leaders, gaps and our choice

| Leader | What they do well | Gap we use | Ours |
| --- | --- | --- | --- |
| Webflow | Visual editing | Page approvals sit in higher plans | Review, approval and roles for everyone |
| HubSpot | Scheduling, versions, forms tied to sales | Content approvals need the top plan | Approval, scheduling and versions included |
| Turner & Townsend | Deep sector research | Large reports, slow to act on | A sector page that starts with the owner's question |

## Our own rating

These are our ratings, not results from user testing.

| Part | Ease of use | Against leaders | Fixed to get there |
| --- | --- | --- | --- |
| Public website | 9.5 | 9 | Uneven columns, rounded percentage, brackets used twice |
| Page editor | 9 | 9 | Phone header wrapped, menu missing from preview, no "changes not live" mark |
| Services and partners | 9 | 9.5 | None below 9 |
| Library | 9 | 9 | None below 9 |
| Enquiries | 9 | 9 | Privacy link hidden until that page is live; consent words made exact |

Left for later: pictures in pages (needs real photos), and drag to reorder (buttons work for everyone now).

## Checks

- 77 feature and unit tests, 3 calculator tests, strict code analysis with no errors.
- Browser walk-through of 12 public and 13 HQ screens at 1440 px, and 12 public and 6 HQ screens at 360 px: no sideways scrolling, unnamed controls or console errors.
- The home page reads in full without JavaScript.

## Start it

`php artisan migrate && php artisan site:install` loads the services, sectors and draft pages. It never overwrites your changes. Run `php artisan inertia:start-ssr` beside the web server.

## Before these pages go live

- A South African lawyer approves Privacy, Terms and Share and Earn.
- Xsulting names a lead and approves a price for each service.
- Xsulting confirms the promises on Governance and How we work. They are drafts.
