# EstateHub regression and mentor-feature test cases

- **Date:** 12 December 2026
- **Environment:** Docker Compose, `http://localhost:8080`, MySQL 8 (`estatehub`)
- **Accounts:** `admin@estatehub.test`, `owner1@estatehub.test`, `agent1@estatehub.test`, `client1@estatehub.test`; password `Password@123`.
- **Demo data:** `docker compose exec web php tools/generate_demo.php` was run twice before the TC rows were added. Counts stayed stable at 75 properties, 15 deals, 27 visits, 82 notifications and 15 payouts, so the generator is idempotent.
- **Link check:** `bash app/src/tools/check_links.sh` reported **Checked 240 links. Failures: 0**.
- **Health:** `/health.php` reports 21 tables, 1 view, 15 triggers and 1 procedure, and all seed-count checks pass.

## Summary

| ID | Case | Role | Result |
| :-- | :--- | :--- | :--- |
| TC15 | Notification appears after approval | Admin → Owner | PASS |
| TC16 | Price drop reaches the favorites client | Owner/Admin → Client | PASS |
| TC17 | Sold favorite is greyed out and cannot be booked | Client | PASS |
| TC18 | Commission uses the agreed rate | Admin | PASS |
| TC19 | Owner payout equals deal amount minus commission | Owner | PASS |
| TC20 | Agent lists a property for a new owner | Agent | PASS |
| TC21 | Owner confirms the listing | Owner | PASS |
| TC22 | Slot booked by the owner is greyed out for the next booking | Owner | PASS |
| TC23 | Admin CSV export matches the filter | Admin | PASS |
| TC24 | Notification reminder for tomorrow's visit | Client | PASS |

## Role regression

Every page below returned HTTP 200 for its role and was covered by `tools/check_links.sh`; protected pages redirected anonymous visitors or returned the role error page.

| Role | Pages exercised | Result |
| :--- | :--- | :--- |
| Guest | `index.php`, `property.php?id=1`, `compare.php`, `auth/login.php`, `auth/register.php` | PASS |
| Client | dashboard, favorites, inquiries, visits, deals/payments, notifications, `visits/book.php` (rejected) | PASS |
| Owner | dashboard, properties, property form, inquiries, visits, payouts, deals/payments | PASS |
| Agent | dashboard, properties, `property_new.php`, inquiries, visits, deals, payments, commissions | PASS |
| Admin | dashboard, properties, users, masters, visits, deals, payments, commissions, reports, export, audit log, health | PASS |

---

## TC15 — Notification appears after approval

1. Create or use a Pending listing owned by an owner, here property **76** owned by user **44**.
2. Sign in as Admin and approve the listing (`admin/properties.php`, action `approve`).
3. Open `notifications.php` as the owner.

**Expected:** Status becomes `Available` and the owner has an unread “Listing status changed” notification with “Your listing was approved”.

**Actual:** Property 76 became `Available`. The owner inbox shows the approval notice and the listing notice.

![TC15 owner notification](screenshots/tc15-owner-approved-notification.png)

## TC16 — Price drop reaches the favorites client

1. Client **client1** favorites property **1** (`Available`).
2. Change the property price from **8,448,150** to **7,941,261**.
3. Open the client favorites page and notifications.

**Expected:** The favorite shows the new price and a price-drop label; the client receives one “Price dropped” notification with the old and new price.

**Actual:** Favorite shows **₹79,41,261** and “Price dropped”. Notification reads “Price dropped from 8,448,150 to 7,941,261”.

![TC16 price drop on a favorite](screenshots/tc16-price-drop-favorite.png)

## TC17 — Sold favorite is greyed out and cannot be booked

1. Client **client1** has property **3** in favorites; the property is `Sold`.
2. Open the favorites list and the Sold/Rented tab.
3. Send `POST api/visit_book.php` for property 3 with a future date.

**Expected:** The card is greyed out and labelled unavailable; the booking API refuses the request.

**Actual:** Card is greyscale with an unavailable badge. API returned HTTP **404**:

```json
{"ok":false,"message":"This property is no longer available for visits."}
```

![TC17 sold favorite greyed out](screenshots/tc17-sold-favorite-greyed.png)

## TC18 — Commission uses the agreed rate

1. Close a deal on property **3** through `CALL sp_close_deal`, with `agreed_commission_rate = 3.75`.
2. Inspect the deal money flow and the commission row.

**Expected:** Commission uses **3.75%** (the agreed rate), not the agent default **2.00%**.

**Actual:** Deal **15**, amount **15,000,000**, agent default **2.00%**, `rate_applied = 3.75`, commission **562,500**. The money-flow card shows Agency **3.75%**.

![TC18 agreed commission rate](screenshots/tc18-agreed-commission-rate.png)

## TC19 — Owner payout equals deal amount minus commission

1. Open the money flow for deal **15** as the property owner.
2. Compare gross, commission and net with `owner_payouts`.

**Expected:** `net_amount = deal_amount - commission_amount`; state is `Pending` until released, then `Paid`.

**Actual:** 15,000,000 − 562,500 = **14,437,500**; payout 18 is `Paid`. Deals 16 and 17 are `Pending`, so both states exist.

![TC19 owner net payout](screenshots/tc19-owner-payout-net.png)

## TC20 — Agent lists a property for a new owner

1. Sign in as **agent1** and open `agent/property_new.php`.
2. Create a new owner `tc20owner1797066144@estatehub.test`.
3. Submit property **76** for that owner.

**Expected:** New owner and property are created; the property is `Pending`, `listed_by_user_id` is the agent, and `owner_confirmed = 0`.

**Actual:** Owner id **15**, user id **44**, property **76**, title “TC20 agent listing for new owner 1797066144”, status `Pending`, `listed_by_user_id = 5`, `owner_confirmed = 0`.

![TC20 agent listing on behalf of owner](screenshots/tc20-agent-new-owner-listing.png)

## TC21 — Owner confirms the listing

1. Sign in as the new owner and open `owner/properties.php`.
2. Confirm the agent-created listing.

**Expected:** `owner_confirmed` becomes 1, the confirmation panel disappears and the owner can track the listing.

**Actual:** `owner_confirmed = 1`; the owner page no longer shows the confirmation panel.

![TC21 owner confirms listing](screenshots/tc21-owner-confirmed-listing.png)

## TC22 — Slot booked by the owner is greyed out for the next booking

1. Owner books a visit for client **client2** on property **1** for **14 Dec 2026, 13:00**.
2. Open `visits/book.php?property_id=1&client_id=2&week=2026-12-14`.
3. Request `api/booking_slots.php` for the same week.

**Expected:** The 13:00 Monday slot is greyed out and marked taken; the API reports `taken = true`.

**Actual:** Screenshot shows Monday 13:00 as taken. API returned `taken = true` for `2026-12-14T13:00`.

![TC22 owner-booked slot is taken](screenshots/tc22-owner-booked-slot-taken.png)

## TC23 — Admin CSV export matches the filter

1. Sign in as Admin and open `admin/export_properties.php`.
2. Set Status = **Sold** and read “Rows that match”.
3. Download the CSV with the same filter.

**Expected:** The preview count, the database count and the CSV data rows are equal; the CSV is UTF-8 with a BOM.

**Actual:** Preview **18**, database `SELECT COUNT(*) ... status='Sold'` **18**, CSV data rows **18**, BOM present. Header row starts with `ID, Title, Type, Location`.

![TC23 CSV filter count](screenshots/tc23-admin-csv-filter-count.png)

## TC24 — Notification reminder for tomorrow's visit

1. Client **client1** has a visit on **13 Dec 2026, 08:00**.
2. Open `notifications.php` on 12 December.

**Expected:** A reminder notification names the property, date and time.

**Actual:** Notification type `reminder`: “Visit tomorrow: 3 BHK Flat in Vijay Nagar on 13 Dec 2026, 08:00 AM”.

![TC24 visit reminder](screenshots/tc24-visit-reminder.png)

---

## Limitations found during this run

- A `Cancelled` visit still blocks its slot because the visit unique keys include cancelled rows.
- Notifications are in-app only; no e-mail or SMS is sent.
- TC15–TC24 use demo/test rows. Property 76, owner 15 and their notifications stay in the database after the run.
- The screenshot for TC18 uses the deal money-flow card because the wide admin commission table is clipped in the preview panel; the values were also checked directly in MySQL.
