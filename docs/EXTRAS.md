# EstateHub extras

Small additions that follow the project rules and improve the product.

## Notifications
- In-app notifications for Admin, Owner, Agent and Client, with a navbar bell, unread count polled every 30 seconds, an inbox page and mark-read/delete actions. Delivery is in-app only; e-mail and SMS stay out of scope.
- Triggers create notices for listing approval/rejection, price drops on favorites, sold/rented favorites, deal closure, payments, new visits, visit status changes, inquiries, commission release and tomorrow's visits.

## Commission and payouts
- Optional `properties.agreed_commission_rate` stores a per-deal rate that can differ from the agent's default. The commission trigger snapshots the rate actually applied.
- `owner_payouts` records gross, commission and net per deal in `Pending` or `Paid` state; Admin releases commission and payouts, and the owner has a printable payout page.
- `commissions` keeps `rate_applied`, `paid_on` and `payment_ref` for audit.

## On-behalf listings
- Agent can create a listing for an existing owner or a new owner from `agent/property_new.php`; the owner account and property are created in one transaction, and the owner receives a one-time password.
- On-behalf listings start `Pending` with `owner_confirmed = 0`; the owner confirms from `owner/properties.php`, and Admin sees the state before approval.

## Booking
- Shared `visits/book.php` for Agent, Owner and Admin: choose a client, a scoped property and an hourly slot from 10:00 to 18:00. Slots taken by the property's agent, the chosen client or the past are greyed out.
- `admin/visits.php` and `owner/visits.php` show the booker role and support Complete, Cancel and Rebook.

## Admin tools
- `admin/properties.php` filters by status, city, type and listing type.
- `admin/export_properties.php`: filter, live row count, column picker, CSV with BOM and formula guard, print/PDF and property sheet. Each export writes an `audit_log` EXPORT row.
- `property.php?id=...&print=1` gives a single-property print sheet.
- `health.php` checks 21 tables, 1 view, 15 triggers, 1 procedure and key seed counts.

## Demo and tests
- `tools/generate_demo.php` is idempotent and adds every new-feature demo row (favorites that became Sold/Rented, one price drop, two agent-listed properties, agreed-rate deals, Pending/Paid payouts, visits by all three booker roles, notifications for every role). Deals are closed with `CALL sp_close_deal`.
- `tools/check_links.sh` checks every page and role plus error pages.
- `docs/TEST_CASES.md` records TC15–TC24 with screenshots.

## Limitations
- A `Cancelled` visit still blocks its slot; the two visit unique keys include cancelled rows.
- Notifications are in-app only.
- The demo generator adds test rows; rerunning it keeps the counts stable but does not remove earlier manual test data.
- CSV export is limited to the filters offered on the export page; there is no saved-report scheduler.
