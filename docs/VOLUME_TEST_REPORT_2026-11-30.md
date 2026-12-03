# AstraTrack volume test, 30 November 2026

Tested on a scaled copy of the database, deleted afterwards: 4,950 shipments, 1,000 clients, 1,113 users (101 active
staff, 1,001 client logins), 4,050 bills, 3,940 payments, 4,950 transactions, 4,221 activity records, 600
notifications per test user. Shipment 1 had 80 documents, about 60 containers and 200 extra status updates.
Roles: admin, staff, client. No page returned a server error and no console errors were seen.

## Findings

| ID | Level | Where | What happens | Recommended fix |
|---|---|---|---|---|
| V-01 | Critical | Billing (all roles) | Every bill loads into one sideways carousel ("Bill 1 of 4050"). Admin: 12 MB, 126,810 elements; staff 4 MB; client 3.7 MB | Server pagination, 20 a page, as a table on desktop and cards on phones. `BillingController.php:137` uses `get()` |
| V-02 | Critical | User Management | All 1,113 users on one page: 4.3 MB, 77,905 px tall, no pager. Filtering runs in the browser | Server pagination, 20 a page, with server search and filters. `UserManagementController.php:30` |
| V-03 | High | Payment Review | 588 payments pending, but the page says "Pending Review 100". Payments after the first 100 cannot be reached. List is 10,901 px tall, pushing other sections far down | Paginate 10 to 20, show the true total, add search, keep the list beside the panel with its own scroll |
| V-04 | High | Client pickers: Add User, Create Bill, Edit Shipment, Billing filter, Transactions filter, Reports filter | 1,000 options in a plain dropdown | Type-to-search picker that asks the server for 20 matches. Add Shipment already offers a suggestion list |
| V-05 | High | Admin search | One long unbroken company name makes the page scroll sideways (1,078 px on a 375 px phone; 1,685 on 1,280) | `overflow-wrap: anywhere` and `min-width: 0` on the result rows |
| V-06 | High | Admin search | Stops at 20 per group with no total and no "View all" | Show "20 of N" and link to the filtered list |
| V-07 | Medium | Reports filters | One long client name stretches the Client dropdown to a whole row and breaks the filter layout | Give the select a fixed `max-width` |
| V-08 | Medium | Shipment details | 80 documents: tab is 5,858 px tall. About 60 containers: Cargo tab is 4,133 px | Show 10, then "Show more", with a filter by document type |
| V-09 | Medium | Assign staff dialog | 101 staff in a scrolling list (5,962 px). Search exists | Sort by fewest open shipments first |
| V-10 | Medium | Staff dashboard | Needs Attention fills the first screen with 8 rows and no total; totals are pushed below | Show 5 and "View all N" |
| V-11 | Medium | Select all on admin shipments | Only unassigned shipments can be ticked, so on a page with none the box does nothing | Disable the box when nothing can be selected, with a hint |
| V-12 | Medium | Shipment, staff and other pagers | 8 rows a page gives 619 pages; only page numbers | Offer 10, 25 or 50 a page and a "Go to page" box |
| V-13 | Low | Phones | Long scrolling: Transactions 7,514 px, Client report 7,498 px, staff dashboard 5,171 px | 10 a page on phones, or collapsible cards |
| V-14 | Low | Admin shipment export | About 2 seconds for 4,950 rows, no progress shown | Show "Preparing" on the button |
| V-15 | Low | Notifications | Next only, no page numbers; "600" badge next to "99+" in the bell | Use the shared pager; show 99+ in both |
| V-16 | Low | Add User | Mobile Number field is not styled like the others (not caused by volume) | Use the same input style |
| V-17 | Low | Page entrance animation | Content was still faded several seconds after loading in the test browser, which may slow animations when in the background | Shorten it and cap the total, or skip it for long lists |

## What held up

- Admin and staff shipment lists, client list, activity, reports and transactions: paginated, 64 to 471 ms.
- Shipments page 300 of 619, and a page number past the end, both load correctly.
- Shipment details with about 200 history entries stays short, because History pages its own list.
- No sideways page scroll at 375 and 1,280 px on any tested page except V-05.
- Role limits on shipments and menus stayed in place.

## Slowest pages

| Page | Server time | Size |
|---|---|---|
| Admin shipment export | 1,946 ms | 501 KB |
| Client dashboard, first load | 1,512 ms | 30 KB |
| Billing (admin) | 911 ms, 2.8 s until the browser finished | 12,048 KB |
| Admin dashboard | 766 ms | 39 KB |
| User Management | 342 ms, 1.4 s until the browser finished | 4,300 KB |

## Limits of this test

Not every button was clicked. Tested: sign-in and sign-out, shipment detail tabs, bulk assign dialog, Add User dialog, user
search, pagers by address. Not tested: submitting forms, uploads, AI reading, email and SMS, many users at once, and large
numbers of shipment requests, archived items or ID verifications. Balances were not checked, because scaled payments all
point at the original bills.

## Fix status (same day)

Fixed and retested on a scaled copy: V-01, V-02, V-03, V-04 (choices still load with the page; the box searches them), V-05, V-06, V-07.
V-08 to V-16 fixed in a second round. V-17: no change needed; the animation takes under one second, and the test browser was hidden, which slows animations.
