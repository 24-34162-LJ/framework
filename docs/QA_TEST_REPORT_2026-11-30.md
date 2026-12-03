# AstraTrack QA Test Report, 30 November 2026

Tested on a copy of the database (`astratrack_qa`, deleted afterwards) with separate QA accounts, the queue
worker off and email not sent. Real records were not changed.

## Instructor security checks

| # | Check | Result | Evidence |
|---|---|---|---|
| 1 | SQL injection on login | PASS | Rejected with "Incorrect email/username or password"; no database error |
| 2 | Script in a text field | PASS | Payload placed directly in stored client, shipment, bill, user, activity and notification fields; no crawled HTML page rendered it raw, and no injected element appeared in the browser. It also shows as text. Typing it through a form was not tested |
| 3 | Back button after logout | PASS | Real browser: Back goes to sign-in; signed-in pages send `no-store` |
| 4 | Changed ID or admin URL | PASS | Client and staff get 403 on tested admin pages; client gets 403/404 on other clients' shipments and documents |
| 5 | Hashed passwords | PASS | All accounts use bcrypt (`$2y$`, 60 characters) |

## Other results

| Test | Result |
|---|---|
| Automated suite | 235 of 235 pass (2 tests added) |
| Page crawl | Admin 70 (crawl limit), staff 58, client 25 pages; no server errors; one broken link remains (QA-06) |
| Bad CSRF token | PASS, friendly 419 page |
| Login limit | PASS, sixth try in a minute gets 429 |
| Inactive account message | PASS |
| Bad URL filters and SQL in search | PASS, no raw errors on the 6 URLs tried |
| Phone, tablet, desktop (admin, 20 pages) | PASS after QA-04 fix; the fixed page was not measured again |
| Phone and tablet (client, 9 pages) | PASS |
| Alt text and field labels | PASS on crawled pages after QA-03 fix |
| Keyboard sign-in | PASS |

## Bugs found

| ID | Bug | Status |
|---|---|---|
| QA-01 | Dashboard "Needs Attention" links gave 404 | Fixed, retested |
| QA-02 | Staff list showed shipments that staff could not open | Fixed, retested |
| QA-03 | Bill item fields had no labels | Fixed, retested |
| QA-04 | Very long staff name widened shipment page on phones | Fixed, not measured again |
| QA-05 | Database error text could reach users in billing and transactions | Fixed in code; error path not triggered live |
| QA-06 | A staff page still links to an unassigned shipment (404). Source page not found | Open, low |
| QA-07 | Session cookie is HTTPS-only. Sign-in fails over plain HTTP from another device (419) | Open: use 127.0.0.1 or an HTTPS tunnel |
| QA-08 | Three real accounts (admin, staff, client) use a common password | Open: owners must change them |

## Not tested

Staff pages on phones, file uploads, ID verification, email/SMS/WhatsApp, AI extraction, payment forms end to end,
full keyboard use, and other browsers.
