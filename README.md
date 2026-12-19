# EstateHub

EstateHub is a real-estate management system for Admins, Owners, Agents and Clients. It covers property discovery with a map, favorites, inquiries, conflict-checked site visits, deals, payments, commissions, owner payouts and reports.

**Stack:** PHP 8, PDO prepared statements, MySQL 8, Bootstrap 5 with a custom theme, jQuery/AJAX, Chart.js, Leaflet/OpenStreetMap, Docker Compose.

## Quick start

```bash
docker compose up -d --build
```

Open:

- App: <http://localhost:8080>
- phpMyAdmin: <http://localhost:8081>

The database imports `db/init/*.sql` on a fresh volume. If the database already exists, apply the mentor-feature migration once:

```bash
docker compose exec -T db mysql -uroot -prootpass estatehub < db/init/06_mentor_features.sql
```

## Demo accounts

Password for every demo account: `Password@123`.

| Role | Accounts |
| :--- | :--- |
| Admin | `admin@estatehub.test` |
| Owner | `owner1@estatehub.test`, `owner2@estatehub.test`, `owner3@estatehub.test` |
| Agent | `agent1@estatehub.test`, `agent2@estatehub.test`, `agent3@estatehub.test` |
| Client | `client1@estatehub.test` … `client4@estatehub.test` |

## Demo data

`tools/generate_demo.php` is idempotent. It creates or updates the data that shows every feature:

- notifications for each role;
- three favorites that became `Sold`/`Rented`, plus one price drop;
- two agent-listed properties: one owner-confirmed, one waiting;
- deals with an agreed commission rate different from the agent default;
- owner payouts in `Pending` and `Paid` states;
- visits booked by Admin, Owner and Agent.
- Every deal is closed with `CALL sp_close_deal`; rows are matched by deterministic titles/checks, so reruns do not duplicate them.

Run it inside the web container:

```bash
docker compose exec web php tools/generate_demo.php
```

## New features

- **Notifications:** navbar bell, 30-second unread poll, inbox, mark read/delete, notifications for approval, price drop, unavailable favorite, deal, payment, visit, inquiry and commission events.
- **Agreed commission:** a property can carry its own rate. `commissions.rate_applied` stores the rate used, and `owner_payouts` stores gross, commission and net.
- **Owner payouts:** `owner/payouts.php` shows Pending and Paid payouts with a printable statement.
- **On-behalf listing:** `agent/property_new.php` lets an agent list for an existing or new owner; the owner confirms from `owner/properties.php`.
- **Shared booking:** `visits/book.php` for Agent, Owner and Admin, with agent/client/past slots greyed out.
- **Admin export:** `admin/export_properties.php` filters, counts rows, picks columns and downloads CSV, print/PDF or a property sheet.
- **Admin visits:** `admin/visits.php` shows the booker role and supports Complete, Cancel and Rebook.

## Pages by role

- **Guest:** properties, map search, property detail, compare, login, register.
- **Client:** dashboard, favorites, inquiries, visits, deals and payments, notifications.
- **Owner:** dashboard, properties, property form, inquiries, visits, payouts, deals and payments.
- **Agent:** dashboard, properties, add property for an owner, inquiries, visits, deals, payments, commissions.
- **Admin:** dashboard, properties, users, masters, visits, deals, payments, commissions, reports, property export, audit log, health.

## Verification

```bash
# All pages, menus, new pages and error pages; every row must PASS
bash app/src/tools/check_links.sh
```

Then sign in as Admin and open `/health.php`. It checks 21 tables, 1 view, 15 triggers, 1 procedure and expected seed counts.

The full regression record, including TC15–TC24 and screenshots, is in [docs/TEST_CASES.md](docs/TEST_CASES.md). Architecture and database details are in [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md); small additions and limitations are in [docs/EXTRAS.md](docs/EXTRAS.md).

## Limitations

- A `Cancelled` visit still blocks its slot because the visit unique keys include cancelled rows.
- Notifications are in-app only; there is no e-mail or SMS.
- There is no online payment gateway.
- The demo generator leaves its test rows in the database.
- CSV export covers the filters offered on the export page; there is no scheduler.

## Project layout

```text
app/src/            PHP application, assets and tools
db/init/            schema, seed and numbered migrations
docs/               architecture, extras, test cases and screenshots
docker-compose.yml  web, MySQL and phpMyAdmin services
```
