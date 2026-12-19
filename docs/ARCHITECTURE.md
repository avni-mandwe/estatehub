# EstateHub — System & Application Architecture

> **Status:** Architecture Specification (Pre-Implementation Blueprint — Awaiting Approval)  
> **Stack:** PHP 8 (PDO prepared statements) · MySQL / MariaDB (InnoDB) · Apache (XAMPP / InfinityFree compatible) · Bootstrap 5 (overridden by custom tokens) · jQuery / AJAX · Chart.js · Leaflet.js (with offline local-map fallback) · Poppins (local `@font-face`)

This document synthesizes the project requirements from [EstateHub_Minor_Project_Synopsis.pdf](file:///Users/avnimandwe/estatehub/docs/EstateHub_Minor_Project_Synopsis.pdf), [EstateHub_Survey_cum_Comparison_Paper.pdf](file:///Users/avnimandwe/estatehub/docs/EstateHub_Survey_cum_Comparison_Paper.pdf), [EstateHub_ER_FD_DB_Diagrams_Corrected.pdf](file:///Users/avnimandwe/estatehub/docs/EstateHub_ER_FD_DB_Diagrams_Corrected.pdf), [01_schema.sql](file:///Users/avnimandwe/estatehub/db/init/01_schema.sql), [02_seed.sql](file:///Users/avnimandwe/estatehub/db/init/02_seed.sql), [.agent/rules/design.md](file:///Users/avnimandwe/estatehub/.agent/rules/design.md), and the UI reference [dashboard.png.jpeg](file:///Users/avnimandwe/estatehub/docs/reference/dashboard.png.jpeg).

---

## 1. Folder Structure under `app/src`

All application source files live under `app/src/` so the directory can be served directly as Apache's `DocumentRoot` (or `htdocs/estatehub`).

```text
app/
└── src/
    ├── index.php                       # Public/Client landing: Split-view Map + Properties Grid + Filter drawer
    ├── property.php                    # Property detail page (gallery, amenities, map pin, price history chart, inquiry & visit booking, print sheet)
    ├── notifications.php               # In-app notification inbox for every signed-in role
    ├── compare.php                     # Side-by-side Property Comparison view (up to 3 properties)
    │
    ├── config/
    │   ├── env.php                     # Environment & DB credentials (localhost XAMPP vs InfinityFree)
    │   ├── database.php                # Singleton PDO connection (ERRMODE_EXCEPTION, EMULATE_PREPARES=false, utf8mb4)
    │   └── constants.php               # App paths, upload limits, pagination size, role enums, currency formatting
    │
    ├── includes/
    │   ├── session.php                 # Secure session init, CSRF token generation/verification, flash messages
    │   ├── auth_guard.php              # require_login(), require_role([...]), role redirect helpers
    │   ├── helpers.php                 # e() XSS escaping, format_inr(), upload_image() validation, json_response()
    │   ├── header.php                  # HTML <head>, offline Poppins @font-face, Bootstrap 5, theme.css, top floating navbar
    │   ├── navbar.php                  # Role-aware floating pill navbar + search/bell/profile dropdown
    │   └── footer.php                  # Toast container, comparison tray bar, Bootstrap/jQuery/app.js includes
    │
    ├── auth/
    │   ├── login.php                   # Email + password login (password_verify) -> redirects to role dashboard
    │   ├── register.php                # Registration for Client / Owner / Agent (transactional users + subtype insert)
    │   ├── logout.php                  # Session destroy + redirect
    │   └── profile.php                 # Shared profile & password update for logged-in user + role subtype details
    │
    ├── admin/
    │   ├── dashboard.php               # Admin overview: KPI cards, Chart.js charts (revenue/city, top agents, status)
    │   ├── properties.php              # Approve Pending listings, assign Agents, change status, edit/delete
    │   ├── visits.php                  # All visits, booker role, Complete/Cancel/Rebook
    │   ├── export_properties.php       # Filtered CSV, print/PDF and property sheet export
    │   ├── users.php                   # Manage Users, Owners, Agents (license_no, commission_rate) & Clients
    │   ├── masters.php                 # Manage Cities, Localities (pincode), Property Types & Amenities
    │   ├── deals.php                   # View all deals, filter by status/type, close a deal via sp_close_deal
    │   ├── payments.php                # Full payment ledger, add instalment/final payment, print receipt
    │   ├── commissions.php             # View all commissions, toggle Pending -> Paid payout status
    │   ├── reports.php                 # Aggregate reports (revenue/city, top agents, uninquired properties) + CSV & Print
    │   └── audit_log.php               # Read-only Audit Trail viewer (PRICE_CHANGE logs from trg_price_audit)
    │
    ├── agent/
    │   ├── dashboard.php               # Agent overview: assigned listings, upcoming visits, pending commissions
    │   ├── properties.php              # Manage assigned properties + add/edit listing + image upload + price edit
    │   ├── property_new.php            # Step 1: choose/register an owner, then open the property form on their behalf
    │   ├── inquiries.php               # View & reply to client inquiries on assigned properties
    │   ├── visits.php                  # Interactive Visit Calendar / slot manager (Scheduled/Completed/Cancelled)
    │   ├── deals.php                   # Close Deal wizard (calls sp_close_deal) + active deals list
    │   ├── payments.php                # Record subsequent instalments/rent against agent's deals
    │   └── commissions.php             # Agent's own commission statement & payout status
    │
    ├── owner/
    │   ├── dashboard.php               # Owner overview: portfolio status counts, inquiries count, deal proceeds
    │   ├── properties.php              # My Properties list (Pending/Available/Booked/Sold/Rented)
    │   ├── property_form.php           # Submit new property or edit Pending/Available listing + photos + amenities
    │   ├── inquiries.php               # Inquiries received on owner's properties (read & reply)
    │   ├── visits.php                  # Visits on owner properties, booker role, Rebook
    │   ├── payouts.php                 # Owner payout statement (gross, commission, net, Pending/Paid)
    │   └── deals_payments.php          # Read-only tracking of deals & payments received on owner's properties
    │
    ├── client/
    │   ├── dashboard.php               # Client overview: preferred budget match, saved count, upcoming visits, active deals
    │   ├── favorites.php               # Saved Favorites grid with quick compare & remove
    │   ├── inquiries.php               # My sent inquiries & status/replies
    │   ├── visits.php                  # My scheduled site visits + book/cancel visit
    │   └── deals_payments.php          # My active/completed deals, payment progress bars, printable receipts
    │
    ├── api/
    │   ├── properties_search.php       # GET JSON/HTML: live AJAX filter (type, listing_type, price, beds, city, locality, bounds)
    │   ├── property_markers.php        # GET JSON: lightweight lat/lng + price + title + badge for Map pins
    │   ├── property_price_history.php  # GET JSON: audit_log PRICE_CHANGE series for Chart.js on property.php
    │   ├── favorite_toggle.php         # POST JSON: toggle favorites row for logged-in Client
    │   ├── inquiry_submit.php          # POST JSON: create inquiry (Client) or reply/update status (Agent/Owner/Admin)
    │   ├── visit_slots.php             # GET JSON: available & booked slots for an agent/property on a chosen date
    │   ├── visit_book.php              # POST JSON: insert site_visits with conflict check & SQLSTATE error mapping
    │   ├── booking_slots.php           # GET JSON: shared week grid; agent/client conflicts and past slots
    │   ├── owner_search.php            # GET JSON: live owner search for agent/admin on-behalf listing
    │   ├── notifications.php           # GET/POST JSON: unread count and latest notification list
    │   ├── deal_close.php              # POST JSON: execute CALL sp_close_deal(...) and return deal + commission summary
    │   ├── payment_add.php             # POST JSON: insert payment (catches trg_payment_limit SQLSTATE 45000)
    │   ├── reports_data.php            # GET JSON: Chart.js datasets for Admin dashboard & reports
    │   └── export_csv.php              # GET CSV: UTF-8 BOM CSV export for Admin reports (revenue, agents, audit)
    │
    ├── assets/
    │   ├── css/
    │   │   ├── bootstrap.min.css       # Local Bootstrap 5 CSS (works offline)
    │   │   ├── leaflet.css             # Local Leaflet CSS for map view
    │   │   └── theme.css               # Design tokens (:root variables), card/pill/navbar/filter/print styles
    │   ├── js/
    │   │   ├── jquery.min.js           # Local jQuery
    │   │   ├── bootstrap.bundle.min.js # Local Bootstrap 5 JS
    │   │   ├── chart.umd.min.js        # Local Chart.js
    │   │   ├── leaflet.js              # Local Leaflet.js
    │   │   ├── app.js                  # Global toasts, CSRF AJAX setup, favorites, compare tray
    │   │   ├── search_map.js           # Split-view Map + AJAX Grid + Filter Drawer + Pin<->Card sync
    │   │   └── charts.js               # Admin analytics & Property price-history chart initializers
    │   ├── fonts/
    │   │   ├── poppins-400.woff2       # Offline Poppins Regular
    │   │   ├── poppins-500.woff2       # Offline Poppins Medium
    │   │   └── poppins-600.woff2       # Offline Poppins SemiBold
    │   └── img/
    │       ├── logo.svg                # EstateHub brand mark
    │       ├── placeholder.jpg         # Fallback property thumbnail
    │       └── seed/                   # p01.jpg ... p12.jpg matching 02_seed.sql
    │
    ├── visits/
    │   └── book.php                    # Shared Agent/Owner/Admin booking page for a client
    ├── uploads/
    │   └── properties/                 # User-uploaded property images (validated MIME + size, .htaccess blocks PHP exec)
    │
    ├── health.php                      # JSON health check: 21 tables, 1 view, 15 triggers, 1 procedure, seed counts
    └── tools/
        ├── generate_demo.php           # idempotent demo data for every feature
        ├── check_links.sh              # every page, role and error page
        └── send_visit_reminders.php    # creates tomorrow-visit reminders
```

---

## 2. Pages & Features per Role (Including Wow Features)

### Shared / Public Discovery Pages (Unauthenticated & Client-facing)
* **Properties Discovery Grid & Map (`index.php`)** — Mirrors [dashboard.png.jpeg](file:///Users/avnimandwe/estatehub/docs/reference/dashboard.png.jpeg):
  * Floating white top navbar with pill active state, global search trigger, notification/activity indicator, and user profile menu.
  * Header bar (`Properties Grid (N)`).
  * **Left Pane (Interactive Map):** Location search box (`Indore`, `Bhopal`, `Pune`, `Jaipur`, or locality), zoom `+/-` pill, dark circular pins with white `For Sale` / `For Rent` tags, active blue pin with floating preview card (thumbnail, title, locality, listing badge, price). Works via Leaflet.js + OSM tiles online, with an automatic SVG/Canvas coordinate-grid fallback when offline.
  * **Right Pane (Search Toolbar + 2-Column Grid + Filter Drawer):**
    * Pill search input (`Search anything`), filter-drawer toggle button, segmented `All / Rent / Buy` pill toggle, and role-gated `+ Add New Property` CTA (redirects Owner/Agent/Admin to property creation).
    * **Collapsible Filter Panel:** Dual-handle `Price Range` slider with min/max boxes, `Property Types` checkboxes (`All Properties`, `Flat`, `Villa`, `Plot`, `Shop`, `Office`, `Row House`), `Bedrooms` pill buttons (`1+` through `5+`), City/Locality dropdown, and Amenities chips.
    * **Property Cards:** Rounded cover image, top-right `For Sale` / `For Rent` white pill, semibold title, muted locality, grey amenity/spec chips (`3 Beds`, `2 Baths`, `Parking`, `Lift`), bold blue INR price (`₹85,00,000` / `₹22,000/mo`), compare-flag toggle, and heart favorite button.
* **Property Detail (`property.php?id=...`)**:
  * Image carousel/gallery (`property_images`), full description, specs (`area_sqft`, `bedrooms`, `bathrooms`, `pincode`), amenities badges, and embedded single-pin location map.
  * **Wow Feature — Price History Chart:** Line chart rendered by Chart.js reading `PRICE_CHANGE` rows from `audit_log` (demonstrated out-of-the-box with Properties 1 and 3 from `02_seed.sql`).
  * **Action Panels:** Favorite button, **Send Inquiry** form, and **Book Site Visit** modal with live agent/property slot availability picker.
* **Property Comparison (`compare.php`)** *(Wow Feature)*:
  * Side-by-side comparison of up to 3 flagged properties (price, price/sq.ft., bedrooms, bathrooms, area, locality/city, amenities matrix).

---

### Role 1: Admin (`admin/*`)
1. **`admin/dashboard.php`** — Agency command center:
   * KPI cards (Total Properties, Available vs. Sold/Rented, Total Deal Volume, Collected Payments, Pending Commissions, Open Inquiries).
   * **Chart.js Visuals:** Revenue per City (bar), Top Agents by Commission & Deals (horizontal bar), Property Status Breakdown (doughnut).
2. **`admin/properties.php`** — Listing governance:
   * View all listings across all statuses (`Pending`, `Available`, `Booked`, `Sold`, `Rented`) with status/city/type/listing filters.
   * One-click **Approve** (`Pending` → `Available`), assign/reassign `agent_id`, edit property price (automatically writes to `audit_log` via `trg_price_audit`), or manage images/amenities. Shows owner confirmation state and warns before approving an unconfirmed on-behalf listing.
3. **`admin/visits.php`** — All visits with the booker role (`Admin`, `Owner`, `Agent`) and Complete/Cancel/Rebook actions.
4. **`admin/export_properties.php`** — Property export: filters, live row count, column picker, CSV (UTF-8 BOM + formula guard), print/PDF and property sheet. Each export writes an `audit_log` EXPORT row.
5. **`admin/users.php`** — User & Role management:
   * Create/view Admins, Owners, Agents (with `license_no`, `commission_rate`, `agency_name`), and Clients (`preferred_budget`).
   * Role integrity enforced by `trg_role_owner`, `trg_role_agent`, `trg_role_client`.
6. **`admin/masters.php`** — Normalized Location & Taxonomy setup:
   * CRUD for `cities`, `localities` (with 6-digit `pincode` regex check + lat/lng), `property_types`, and `amenities`.
7. **`admin/deals.php`** — All Deals & Deal Closure:
   * Filter deals by `Active / Completed / Cancelled` and `Sale / Rent`.
   * **Atomic Deal Closure Wizard** calling `CALL sp_close_deal(...)` with live SQL error feedback if `trg_deal_block` rejects a non-Available property or mismatched deal type.
8. **`admin/payments.php`** — Agency Payment Ledger:
   * View all payments across deals, record subsequent `Instalment` / `Final` / `Rent` payments, live progress bar (`paid / deal_amount`), and `trg_payment_limit` protection against overpayment.
9. **`admin/commissions.php`** — Commission Payout Manager:
   * Inspect auto-generated commission snapshots (`deal_amount × commission_rate / 100`) and mark `Pending` → `Paid`.
10. **`admin/reports.php`** — Executive Analytics & Exports *(Wow Feature)*:
   * Revenue by City & Month, Top Agents leaderboard, Property Status distribution, and **Uninquired Properties** (`NOT IN` / `LEFT JOIN` subquery report).
   * **CSV Export** (`api/export_csv.php`) and **Print-Ready View** (`@media print`).
11. **`admin/audit_log.php`** — Immutable Audit Trail:
   * Searchable/filterable log of `audit_log` entries (`table_name`, `record_id`, `action`, `old_value`, `new_value`, `changed_at`) with direct links to affected properties.

---

### Role 2: Agent (`agent/*`)
1. **`agent/dashboard.php`** — Agent workspace:
   * Assigned properties count, today/upcoming scheduled site visits, open inquiries needing reply, and total earned vs. pending commission.
2. **`agent/properties.php`** — Assigned Listings CRUD:
   * Create/edit assigned listings, upload cover/gallery photos, toggle amenities, update price (triggers `trg_price_audit`).
   * Add New Property opens `agent/property_new.php`: select an existing owner or create a new owner (one transaction, one-time 10-character password), then submit the property on the owner's behalf.
3. **`agent/inquiries.php`** — Inquiry Inbox:
   * View client inquiries on assigned properties, reply to client, update status (`Open` → `Replied` → `Closed`).
4. **`agent/visits.php`** — Conflict-Free Visit Scheduler *(Wow Feature)*:
   * Daily/weekly visit calendar for the agent (`Scheduled`, `Completed`, `Cancelled`).
   * Schedule a visit on behalf of a client or mark visits `Completed` / `Cancelled`; highlights conflicts prevented by `uq_visit_agent_time` and `uq_visit_client_time`.
   * Shared booking page `visits/book.php` (Agent, Owner, Admin) lets the user pick a client, a scoped property and an hourly slot from 10:00 to 18:00; slots used by the property's agent or the chosen client are greyed out.
   * *Known limitation:* a `Cancelled` visit still blocks its slot because `uq_visit_agent_time` and `uq_visit_client_time` include every status. The booking endpoint counts cancelled visits as taken and the user must choose a different slot (see the mitigation note below).
5. **`agent/deals.php`** — Close Deal Workbench *(Wow Feature)*:
   * Guided 2-step form (Select Available Assigned Property + Client + First Payment) invoking `CALL sp_close_deal(...)`.
   * Displays the resulting Deal ID, automatic property status flip (`Sold` / `Rented`), and newly minted Commission snapshot.
6. **`agent/payments.php`** — Deal Payment Collection:
   * Record `Instalment`, `Final`, or monthly `Rent` payments on assigned deals; shows live remaining balance (`trg_payment_limit` guarded).
7. **`agent/commissions.php`** — My Commission Ledger:
   * Read-only breakdown of commissions per closed deal, rate snapshot, and `Pending / Paid` status.

---

### Role 3: Owner (`owner/*`)
1. **`owner/dashboard.php`** — Owner Portfolio Summary:
   * Total listed properties by status (`Pending`, `Available`, `Booked`, `Sold`, `Rented`), total inquiries received, and total deal value / payments collected.
2. **`owner/properties.php`** — My Properties:
   * Track approval status (`Pending` awaiting Admin approval vs. `Available`), assigned Agent details, and quick price-history modal.
3. **`owner/property_form.php`** — List / Edit Property:
   * Submit a new property (defaults to `Pending` until Admin approves) with multi-image upload, amenity checkboxes, and locality pin selector.
4. **`owner/inquiries.php`** — Property Inquiries:
   * View inquiries on owner's properties and post owner responses (`Replied`).
5. **`owner/visits.php`** — Visits on My Properties:
   * Book a visit for a client on an owner property and track visits booked by the owner, an agent or the admin (`booked_by_role`).
6. **`owner/payouts.php`** — Owner Payouts:
   * Payout statement per deal with gross, commission, net and `Pending` / `Paid` state; printable.
7. **`owner/deals_payments.php`** — Deals & Proceeds Tracker:
   * View deals closed on owner's properties and payment receipts collected toward each deal.

---

### Role 4: Client (`client/*`)
1. **`client/dashboard.php`** — Buyer / Tenant Home:
   * Budget-matched recommendations (`properties.price <= clients.preferred_budget`), saved favorites preview, next scheduled site visits, and active deals/payments.
2. **`client/favorites.php`** — Saved Wishlist:
   * Grid of saved properties (`favorites`), one-click remove, and send-to-compare tray.
3. **`client/inquiries.php`** — My Inquiries:
   * Track sent inquiries and read Agent/Owner replies (`Open`, `Replied`, `Closed`).
4. **`client/visits.php`** — My Site Visits:
   * View scheduled/completed/cancelled visits and book new slots using the live conflict-checked slot picker (`api/visit_slots.php` + `api/visit_book.php`).
5. **`client/deals_payments.php`** — My Deals & Payment Receipts:
   * View active/completed deals, instalment progress bar, itemized payment history, and printable payment receipt view.
6. **`client/favorites.php`** also shows Sold/Rented favorites greyed out with a “no longer available” badge; `notifications.php` lists price-drop and visit-reminder notices for the client.

---

### Health and Demo Tools
* **`health.php`**: Verifies table row counts, view presence (`v_available_properties`), expected 21 tables / 1 view / 15 triggers / 1 procedure, and key seed counts.
* **`tools/generate_demo.php`**: Idempotent demo data for TC15–TC24.
* **`tools/check_links.sh`**: Checks every page, role and error page.

---

## 3. Page-to-Database Mapping Table

Every application page and API endpoint maps explicitly to the tables, view (`v_available_properties`), triggers, and stored procedure (`sp_close_deal`) defined in [01_schema.sql](file:///Users/avnimandwe/estatehub/db/init/01_schema.sql).

| Page / Endpoint | Role(s) | Tables Read / Written | View Used | Triggers Triggered | Stored Procedure |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `index.php` & `api/properties_search.php` | Public / All | `properties`, `property_images`, `property_amenities`, `amenities`, `favorites`, `property_types`, `localities`, `cities` | `v_available_properties` | — | — |
| `api/property_markers.php` | Public / All | `properties`, `property_images`, `localities`, `cities` | `v_available_properties` | — | — |
| `property.php` | Public / All | `properties`, `property_images`, `property_amenities`, `amenities`, `localities`, `cities`, `property_types`, `agents`, `users`, `favorites`, `audit_log` | `v_available_properties` (for public check) | — | — |
| `api/property_price_history.php` | Public / All | `audit_log`, `properties` | — | — | — |
| `compare.php` | Public / All | `properties`, `property_types`, `localities`, `cities`, `property_amenities`, `amenities`, `property_images` | `v_available_properties` | — | — |
| `auth/login.php` | Guest | `users`, `owners`, `agents`, `clients` | — | — | — |
| `auth/register.php` | Guest | `users` (W), `owners` / `agents` / `clients` (W) | — | `trg_role_owner`, `trg_role_agent`, `trg_role_client` | — |
| `auth/profile.php` | All Logged-in | `users` (R/W), `owners` / `agents` / `clients` (R/W) | — | — | — |
| `api/favorite_toggle.php` & `client/favorites.php` | Client | `favorites` (R/W), `properties`, `property_images`, `localities` | `v_available_properties` | — | — |
| `api/inquiry_submit.php` | Client, Agent, Owner, Admin | `inquiries` (R/W), `properties`, `clients`, `users` | — | — | — |
| `api/visit_slots.php` & `api/visit_book.php` | Client, Agent, Admin | `site_visits` (R/W), `properties`, `agents`, `clients` (plus `UNIQUE(agent_id, visit_datetime)` & `UNIQUE(client_id, visit_datetime)`) | — | — | — |
| `client/dashboard.php` | Client | `clients`, `properties`, `favorites`, `inquiries`, `site_visits`, `deals`, `payments` | `v_available_properties` | — | — |
| `client/inquiries.php` | Client | `inquiries`, `properties`, `localities`, `agents`, `users` | — | — | — |
| `client/visits.php` | Client | `site_visits` (R/W), `properties`, `agents`, `users`, `localities` | — | — | — |
| `client/deals_payments.php` | Client | `deals`, `payments`, `properties`, `agents`, `users`, `localities` | — | — | — |
| `owner/dashboard.php` | Owner | `owners`, `properties`, `inquiries`, `deals`, `payments` | — | — | — |
| `owner/properties.php` | Owner | `properties`, `property_images`, `property_types`, `localities`, `cities`, `agents`, `users` | — | — | — |
| `owner/property_form.php` | Owner | `properties` (R/W), `property_images` (W), `property_amenities` (W), `property_types`, `localities`, `cities`, `amenities` | — | `trg_price_audit` (on price update) | — |
| `owner/inquiries.php` | Owner | `inquiries` (R/W), `properties`, `clients`, `users` | — | — | — |
| `owner/deals_payments.php` | Owner | `deals`, `payments`, `properties`, `clients`, `agents`, `users` | — | — | — |
| `agent/dashboard.php` | Agent | `agents`, `properties`, `site_visits`, `inquiries`, `deals`, `commissions` | — | — | — |
| `agent/properties.php` | Agent | `properties` (R/W), `property_images` (R/W), `property_amenities` (R/W), `property_types`, `localities`, `cities`, `amenities` | — | `trg_price_audit` (on price update) | — |
| `agent/inquiries.php` | Agent | `inquiries` (R/W), `properties`, `clients`, `users` | — | — | — |
| `agent/visits.php` | Agent | `site_visits` (R/W), `properties`, `clients`, `users` | — | — | — |
| `agent/deals.php` & `api/deal_close.php` | Agent, Admin | `deals` (W via SP), `payments` (W via SP), `properties` (R/W via trigger), `commissions` (W via trigger), `owner_payouts` (W via trigger), `clients`, `agents`, `users` | `v_available_properties` (for selectable listings) | `trg_deal_block`, `trg_deal_commission`, `trg_payment_limit` | `sp_close_deal` |
| `agent/payments.php` & `api/payment_add.php` | Agent, Admin | `payments` (R/W), `deals` (R/W), `properties`, `clients`, `users` | — | `trg_payment_limit` | — |
| `agent/commissions.php` | Agent | `commissions`, `deals`, `properties`, `clients` | — | — | — |
| `admin/dashboard.php` & `api/reports_data.php` | Admin | `properties`, `deals`, `payments`, `commissions`, `inquiries`, `site_visits`, `agents`, `users`, `cities`, `localities` | — | — | — |
| `admin/properties.php` | Admin | `properties` (R/W), `property_images` (R/W), `property_amenities` (R/W), `owners`, `agents`, `localities`, `cities`, `property_types` | — | `trg_price_audit` (on price edit) | — |
| `admin/users.php` | Admin | `users` (R/W), `owners` (R/W), `agents` (R/W), `clients` (R/W) | — | `trg_role_owner`, `trg_role_agent`, `trg_role_client` | — |
| `admin/masters.php` | Admin | `cities` (R/W), `localities` (R/W), `property_types` (R/W), `amenities` (R/W) | — | — | — |
| `admin/deals.php` | Admin | `deals` (R/W), `payments` (W via SP), `properties`, `clients`, `agents`, `commissions`, `owner_payouts` | `v_available_properties` | `trg_deal_block`, `trg_deal_commission`, `trg_payment_limit` | `sp_close_deal` |
| `admin/payments.php` | Admin | `payments` (R/W), `deals`, `properties`, `clients`, `agents`, `users` | — | `trg_payment_limit` | — |
| `admin/commissions.php` | Admin | `commissions` (R/W), `deals`, `agents`, `users`, `properties` | — | — | — |
| `admin/reports.php` & `api/export_csv.php` | Admin | `deals`, `payments`, `commissions`, `properties`, `inquiries`, `cities`, `localities`, `agents`, `users` | `v_available_properties` | — | — |
| `admin/audit_log.php` | Admin | `audit_log` (R only), `properties` | — | *(Read-only; populated by `trg_price_audit`)* | — |
| `notifications.php` & `api/notifications.php` | All logged-in | `notifications` (R/W) | — | Populated by notify triggers | — |
| `visits/book.php` & `api/booking_slots.php` | Agent, Owner, Admin | `site_visits` (R/W), `properties`, `agents`, `clients` | — | `trg_visit_notify` | — |
| `owner/payouts.php` & `owner/visits.php` | Owner | `owner_payouts`, `deals`, `site_visits`, `properties`, `clients`, `users` | — | `trg_visit_notify` | — |
| `admin/visits.php` & `admin/export_properties.php` | Admin | `site_visits`, `properties`, `deals`, `payments`, `commissions`, `audit_log` (W export row) | `v_available_properties` | — | — |
| `agent/property_new.php` & `api/owner_search.php` | Agent, Admin | `users` (W), `owners` (W), `properties` (W), `property_images` (W), `property_amenities` (W) | — | `trg_price_audit` | — |
| `health.php`, `tools/generate_demo.php`, `tools/check_links.sh` | Admin / CLI | `INFORMATION_SCHEMA`, all demo tables | `v_available_properties` | Verifies all 15 triggers | Verifies `sp_close_deal` |

---

## 4. Schema Additions (Applied)

> **Applied migrations:** `03_map_columns.sql`, `03_pincodes.sql`, `04_view_update.sql`, `05_indexes.sql` and `06_mentor_features.sql` are all applied. The notes below are kept as design history; section 7 lists the mentor additions that are now live.

Per instructions, [01_schema.sql](file:///Users/avnimandwe/estatehub/db/init/01_schema.sql) and [02_seed.sql](file:///Users/avnimandwe/estatehub/db/init/02_seed.sql) remain untouched. All recommended additions should be placed in **proposed new SQL files** for review and approval before execution:

### Proposed File A: `db/init/03_schema_additions.sql` (UI, Map & Workflow Extensions)
1. **Map Coordinates on `properties` & `localities`:**
   * `ALTER TABLE properties ADD COLUMN latitude DECIMAL(9,6) NULL AFTER locality_id, ADD COLUMN longitude DECIMAL(9,6) NULL AFTER latitude;`
   * `ALTER TABLE localities ADD COLUMN latitude DECIMAL(9,6) NULL AFTER city_id, ADD COLUMN longitude DECIMAL(9,6) NULL AFTER latitude;`
   * *Why:* Powers the split-pane interactive map, property pins, bounding-box viewport filtering, and locality jump/center fallback when a property pin inherits its locality coordinates.
   * Includes seed `UPDATE` statements giving accurate Indore, Bhopal, Pune, and Jaipur coordinates to the 12 localities and 12 properties in `02_seed.sql`.
2. **Bathrooms Count on `properties`:**
   * `ALTER TABLE properties ADD COLUMN bathrooms TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER bedrooms;`
   * `ALTER TABLE properties ADD CONSTRAINT chk_prop_bathrooms CHECK (bathrooms >= 0);`
   * *Why:* Matches the property card metadata chips (`3 Beds`, `2 Baths`, amenities) specified in [.agent/rules/design.md](file:///Users/avnimandwe/estatehub/.agent/rules/design.md) and [dashboard.png.jpeg](file:///Users/avnimandwe/estatehub/docs/reference/dashboard.png.jpeg).
   * Note: We should also extend `v_available_properties` (`CREATE OR REPLACE VIEW v_available_properties AS ...`) to expose `p.bathrooms`, `p.latitude`, and `p.longitude` (while continuing to hide owner contact details).
3. **Inquiry Reply Columns on `inquiries`:**
   * `ALTER TABLE inquiries ADD COLUMN reply_message VARCHAR(1000) NULL AFTER message, ADD COLUMN replied_by INT UNSIGNED NULL AFTER reply_message, ADD COLUMN replied_at TIMESTAMP NULL AFTER replied_by;`
   * Optional FK `fk_inq_replied_by` referencing `users(user_id) ON DELETE SET NULL`.
   * *Why:* Currently `inquiries` only has `message` and `status ENUM('Open','Replied','Closed')`; without reply columns, Agents/Owners cannot store the reply text visible to Clients.
4. **Site Visit Slot Limitation Mitigation (Optional / Recommended):**
   * As documented in `01_schema.sql` lines 205–206, `uq_visit_agent_time (agent_id, visit_datetime)` and `uq_visit_client_time (client_id, visit_datetime)` also block re-booking a slot occupied by a `Cancelled` visit.
   * *Proposed option:* Add an active-slot generated column `active_slot_dt DATETIME GENERATED ALWAYS AS (IF(status = 'Cancelled', NULL, visit_datetime)) STORED` and move the two `UNIQUE` keys onto `(agent_id, active_slot_dt)` and `(client_id, active_slot_dt)` (MySQL allows multiple `NULL`s in `UNIQUE` indexes). *Note:* Confirm MySQL/MariaDB version compatibility on InfinityFree before enabling generated columns, or alternatively delete/reschedule cancelled slots cleanly in PHP while keeping the `UNIQUE` key intact for viva TC07.

### Proposed File B: `db/init/05_indexes.sql` (Already Referenced in `01_schema.sql`)
* As noted in `01_schema.sql` lines 101–103, performance indexes are intentionally deferred to `05_indexes.sql` so `EXPLAIN` before/after comparisons can be demonstrated:
  * `CREATE INDEX idx_prop_status_type_price ON properties (status, listing_type, price);`
  * `CREATE INDEX idx_prop_locality_status ON properties (locality_id, status);`
  * `CREATE INDEX idx_prop_bedrooms_price ON properties (bedrooms, price);`
  * `CREATE INDEX idx_prop_coords ON properties (latitude, longitude);`
  * `CREATE INDEX idx_deals_date_status ON deals (deal_date, status);`
  * `CREATE INDEX idx_audit_table_changed ON audit_log (table_name, changed_at);`

### Reconciliation Note: `01_schema.sql` (18 tables) vs. Corrected ER/FD PDF (19 tables)
* In [EstateHub_ER_FD_DB_Diagrams_Corrected.pdf](file:///Users/avnimandwe/estatehub/docs/EstateHub_ER_FD_DB_Diagrams_Corrected.pdf) (pages 2–5), a 19th table `pincodes (pincode PK, city_id FK)` was proposed to remove the transitive dependency `locality_id -> pincode -> city_id`, and `commissions.agent_id` was noted as removable because `deals` already holds `agent_id`.
* Meanwhile, `01_schema.sql` and `02_seed.sql` implement the 18-table schema (`localities.city_id` and `commissions.agent_id`).
* **Recommendation:** Keep `01_schema.sql` as the baseline for compatibility with `02_seed.sql` and the existing `trg_deal_commission` trigger, OR review whether to add a separate optional `db/init/04_3nf_pincodes_alignment.sql` migration if you want the live database to match the 19-table corrected PDF diagram 1:1.

---

## 5. Design Tokens (Extracted from `dashboard.png.jpeg` & `.agent/rules/design.md`)

All tokens live in `app/src/assets/css/theme.css` and override Bootstrap 5 defaults (never using the legacy `#2B2E83` navy).

### Typography
* **Font Family:** `'Poppins', sans-serif` (loaded offline from `app/src/assets/fonts/` via `@font-face`)
* **Weights:** `400` (body/muted labels), `500` (nav links, chips, buttons), `600` (card titles, prices, section headings)

### Colours
| Token | Hex / Value | Usage in Reference UI |
| :--- | :--- | :--- |
| `--page-bg` | `#E8F0FB` | Soft cool blue-grey canvas behind all floating cards |
| `--card-bg` | `#FFFFFF` | Floating navbar, header bar, property cards, filter card, map preview popover |
| `--panel-bg` | `#F7F9FC` | Inner search bar fill, min/max price input boxes, inactive bedroom pills |
| `--primary` | `#1A7BFF` | Active nav pill, active `All/Rent/Buy` segment, `+ Add New Property` CTA, prices, active bedroom pill, price slider track/thumbs, active map pin |
| `--primary-dark` | `#0F63D6` | Hover / active press state for primary buttons & links |
| `--text` | `#1C2230` | Primary headings (`Properties Grid`), property titles, dark text |
| `--text-secondary` | `#4A5568` | Inactive navbar links (`Dashboard`, `Agents`, `Clients`...) |
| `--muted` | `#8A94A6` | Locality subtitles, `(189)` count, icons, `to` separator, placeholder text |
| `--chip-bg` | `#F0F2F6` | Spec & amenity chips (`3 Beds`, `2 Baths`, `Pool`), icon circle buttons, segmented toggle track |
| `--border` | `#E3E8F0` | Subtle dividers and outline icon buttons (favorite/compare squares) |
| `--pin-dark` | `#1B2644` | Dark circular map marker dots beneath `For Sale` / `For Rent` map tags |
| `--success` | `#22A06B` | `Available` / `Completed` / `Paid` badges & positive toasts |
| `--warning` | `#F59E0B` | `Pending` / `Booked` / `Scheduled` status badges |
| `--danger` | `#E5484D` | `Cancelled` / error alerts / heart-favorited fill |

### Border Radius
* `--radius-nav: 18px` — Top floating navigation bar & page title bar
* `--radius-card: 18px` — Property cards, Filter panel, Map container
* `--radius-popover: 14px` — Map floating property preview card
* `--radius-media: 12px` — Property thumbnail image inside cards
* `--radius-input: 10px` — Price min/max boxes, bedroom pills, small action square buttons (`8px–10px`)
* `--radius-pill: 9999px` — Nav active pill, search inputs, segmented toggle, CTA buttons, `For Sale`/`For Rent` badges, amenity chips

### Shadows
* `--shadow-nav: 0 4px 20px rgba(28, 34, 48, 0.05)` — Floating navbar & title bar
* `--shadow-card: 0 6px 24px rgba(28, 34, 48, 0.06)` — Property cards & Filter panel
* `--shadow-card-hover: 0 12px 30px rgba(26, 123, 255, 0.12)` — Card hover lift
* `--shadow-popover: 0 10px 28px rgba(28, 34, 48, 0.14)` — Map active pin preview card & zoom controls
* `--shadow-pin: 0 3px 10px rgba(28, 34, 48, 0.18)` — Map `For Sale` / `For Rent` pin pills

### Spacing & Layout Grid
* **Base Unit:** `4px` (`--space-1: 4px`, `--space-2: 8px`, `--space-3: 12px`, `--space-4: 16px`, `--space-5: 20px`, `--space-6: 24px`)
* **Outer Shell Padding:** `16px–20px` around the viewport
* **Navbar Height:** `64px` (`padding: 10px 20px`), bottom margin `14px`
* **Split Discovery Layout:** Left Map Pane `~40%` (`col-xl-5`) / Right Results + Filter Pane `~60%` (`col-xl-7`), `16px` gutter
* **Property Grid + Filter Split:** 2-column property cards (`16px` gap) beside `270px–290px` Filter panel (`16px` internal padding)

---

## 6. Build Phases Plan

Each phase ends with verification against the test cases (`TC01`–`TC24`) and targets from [EstateHub_Minor_Project_Synopsis.pdf](file:///Users/avnimandwe/estatehub/docs/EstateHub_Minor_Project_Synopsis.pdf).

### Phase 0: Schema Additions & Local Assets Setup
1. Review and approve proposed `db/init/03_schema_additions.sql` (lat/lng, bathrooms, inquiry replies, updated `v_available_properties`) and `db/init/05_indexes.sql`.
2. Download local offline assets into `app/src/assets/` (Poppins `.woff2`, Bootstrap 5, jQuery, Chart.js, Leaflet.js) and copy/place 12 property seed images in `app/src/assets/img/seed/` (`p01.jpg`–`p12.jpg`).
3. Verify clean import of `01_schema.sql`, `02_seed.sql`, and approved `03_schema_additions.sql` in MySQL/MariaDB.

### Phase 1: Foundation, Design System & Authentication (`config/`, `includes/`, `auth/`)
1. Build `config/database.php`, `includes/session.php` (CSRF + flash), `includes/auth_guard.php`, and `includes/helpers.php`.
2. Implement `assets/css/theme.css` with all extracted tokens, offline `@font-face` Poppins, floating pill navbar, and shared components.
3. Build `auth/login.php`, `auth/register.php` (exercising `trg_role_owner`, `trg_role_agent`, `trg_role_client`), `auth/logout.php`, and `auth/profile.php`.
4. **Verify:** `TC01` (valid login per role), `TC02` (invalid login rejected), `TC03` (unauthorized role URL blocked/redirected).

### Phase 2: Public/Client Discovery, Live AJAX Search & Interactive Map (`index.php`, `property.php`, `compare.php`, `api/`)
1. Implement `api/properties_search.php` and `api/property_markers.php` querying `v_available_properties` + amenities/images.
2. Build `index.php` matching `dashboard.png.jpeg`: split-pane Leaflet map + floating pin preview + 2-column grid + segmented `All/Rent/Buy` toggle + collapsible `Filter` drawer (price range slider, types checkboxes, bedroom pills).
3. Build `property.php` with photo gallery, amenities, single-pin map, and **Price History Chart** (`api/property_price_history.php` reading `audit_log`), plus `compare.php`.
4. **Verify:** `TC06` (AJAX multi-filter search under 2s without reload) and card ↔ map pin synchronization.

### Phase 3: Property CRUD, Favorites, Inquiries & Site-Visit Conflict Scheduler (`owner/`, `agent/`, `client/`, `admin/`)
1. Build `owner/properties.php`, `owner/property_form.php`, `agent/properties.php`, and `admin/properties.php` (listing creation with `uploads/properties/` MIME/size validation, Admin `Pending → Available` approval, price edits writing to `audit_log`).
2. Build `admin/users.php` and `admin/masters.php` (Cities, Localities, Types, Amenities).
3. Build `api/favorite_toggle.php` + `client/favorites.php`, and `api/inquiry_submit.php` + role inquiry pages (`client/`, `owner/`, `agent/`).
4. Build `api/visit_slots.php`, `api/visit_book.php`, and `client/visits.php` / `agent/visits.php` enforcing slot conflict checks and surfacing `uq_visit_agent_time` / `uq_visit_client_time`.
5. **Verify:** `TC04` (add property + upload), `TC05` (invalid file type/size rejected), `TC07` (double-booked visit rejected).

### Phase 4: Transactional Core — Deals, Payments & Commissions (`sp_close_deal`, Triggers)
1. Build `api/deal_close.php`, `agent/deals.php`, and `admin/deals.php` executing `CALL sp_close_deal(...)` inside the database transaction.
2. Surface clean user-facing error handling when `trg_deal_block` blocks a non-Available property or mismatched `deal_type`, or when a rollback occurs.
3. Build `api/payment_add.php`, `agent/payments.php`, `admin/payments.php`, `owner/deals_payments.php`, and `client/deals_payments.php` (progress bar + printable receipt + `trg_payment_limit` protection).
4. Build `agent/commissions.php` and `admin/commissions.php` (snapshot verification + `Pending → Paid` settlement).
5. **Verify:** `TC08` (close deal), `TC09` (deal on Sold/Rented blocked by `trg_deal_block`), `TC10` (2% commission on 50,00,000 = 1,00,000), `TC11` (transaction rollback on payment failure leaves zero partial data).

### Phase 5: Analytics, Reports, Audit Log, DBMS Viva Tools & Final QA
1. Build `admin/dashboard.php`, `api/reports_data.php`, `admin/reports.php`, and `api/export_csv.php` (Chart.js revenue/city, top agents, status breakdown, uninquired properties, CSV export, print styles).
2. Build `admin/audit_log.php` displaying `trg_price_audit` history.
3. Build `health.php`; apply `05_indexes.sql`.
4. Run full end-to-end verification across `TC01`–`TC24` and all 4 role portals.

---

## 7. Implemented Mentor Features (Notifications, Commission, On-Behalf Listing and Booking)

### 7.1 New tables and columns
* `notifications` — per-user in-app inbox (`type`, `title`, `message`, `link`, `is_read`, `created_at`), indexed by `(user_id, is_read, created_at)`.
* `owner_payouts` — one row per deal: `gross_amount`, `commission_amount`, `net_amount`, `status ENUM('Pending','Paid')`, `paid_on`; unique on `deal_id`.
* `properties.agreed_commission_rate` — optional rate for one deal; falls back to the agent rate when NULL.
* `properties.listed_by_user_id`, `properties.owner_confirmed` — on-behalf listing and owner confirmation.
* `site_visits.booked_by_user_id`, `site_visits.booked_by_role` — who booked the visit.
* `commissions.rate_applied`, `commissions.paid_on`, `commissions.payment_ref` — settlement audit fields.

### 7.2 New triggers (15 total)
1. `trg_role_owner`, `trg_role_agent`, `trg_role_client` — role profile integrity.
2. `trg_deal_block`, `trg_payment_limit` — deal and payment guards.
3. `trg_price_audit` — price-change audit rows.
4. `trg_deal_commission` — property status, commission snapshot with agreed rate, and owner payout row.
5. `trg_property_status_notify` — status changes, owner/agent notices and favorite-unavailable notices; also price-drop notices for favorites.
6. `trg_deal_notify`, `trg_payment_notify`, `trg_visit_notify`, `trg_visit_status_notify`, `trg_inquiry_notify` — workflow notices.
7. `trg_commission_paid_on`, `trg_commission_notify` — paid date and agent notice when a commission is released.

### 7.3 Notification and commission flow
```mermaid
flowchart LR
    A[CALL sp_close_deal] --> B[(deals)]
    B --> C[trg_deal_commission]
    C --> D[Property Sold or Rented]
    C --> E[(commissions: rate_applied and amount)]
    C --> F[(owner_payouts: Pending)]
    D --> G[trg_property_status_notify]
    G --> H[Owner, agent and favorite-client notifications]
    E --> I[Admin marks commission Paid]
    I --> J[trg_commission_notify]
    J --> K[Agent notification]
    F --> L[Admin releases payout]
    L --> M[Owner payout becomes Paid]
```

```mermaid
flowchart LR
    A[Status, price, deal, payment, visit or inquiry change] --> B[Database trigger]
    B --> C[(notifications)]
    C --> D[Navbar bell poll every 30 seconds]
    C --> E[notifications.php inbox]
    E --> F[Mark read, delete or open linked page]
```

### 7.4 New pages and endpoints
* Shared: `notifications.php`, `visits/book.php`, `api/booking_slots.php`, `api/notifications.php`.
* Admin: `admin/visits.php`, `admin/export_properties.php`; `admin/properties.php` now has filters, export links and owner-confirmation state.
* Agent: `agent/property_new.php`, `api/owner_search.php`.
* Owner: `owner/visits.php`, `owner/payouts.php`.
* Print: `property.php?id=&print=1` produces the single-property sheet.

### 7.5 Demo and regression tools
* `tools/generate_demo.php` is idempotent: it adds favorites that become Sold/Rented, a price drop, two agent-listed properties (one confirmed, one waiting), agreed-rate deals, Pending/Paid payouts, all three booker roles and per-role notifications. Every deal uses `CALL sp_close_deal`.
* `tools/check_links.sh` checks every menu, new page and role, plus error pages; it must report zero failures.
* `docs/TEST_CASES.md` records TC15–TC24 with screenshots; `health.php` reports expected 21 tables and 15 triggers.
