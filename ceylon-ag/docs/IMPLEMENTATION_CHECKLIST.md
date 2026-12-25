# Ceylon AG Courier Management: Stage 1 Inspection & Implementation Checklist

Inspected 2026-12-14. Laravel 12.74, PHP 8.2, MySQL database `ceylon_ag_del`, Bootstrap 5 + Vite, Alpine.js. Tests run on in-memory SQLite.

## 1. What already exists and works

| Area | Status | Notes |
|---|---|---|
| Login / logout | ✅ Working | Breeze controllers; session regenerated on login |
| Login rate limiting | ✅ Working | 5 attempts per email+IP (`LoginRequest`) |
| Roles `admin` / `delivery_man` | ✅ Working | `users.role` enum, default `delivery_man` |
| Public registration → Delivery Man only | ✅ Working | Role is set outside mass assignment; status `pending`, `is_active=false` |
| Pending / rejected users blocked from login | ✅ Working | Checked in `LoginRequest::authenticate()` |
| Admin approve / reject registrations | ✅ Working | `DeliveryManRegistrationController`, wrapped in a transaction |
| Role middleware | ✅ Working | `admin`, `delivery_man` aliases in `bootstrap/app.php` |
| Role-based dashboard redirect | ✅ Working | `/dashboard` → admin or delivery dashboard |
| Public homepage | ✅ Working | `public-home.blade.php`, green brand gradient |
| Bootstrap layout + navbar | ✅ Working | `layouts/app`, `layouts/navigation`, `layouts/guest` |
| Test suite | ✅ 30 tests pass | Includes `RoleDashboardTest` (7 role tests) |

Current data: 1 admin (id 1), 1 approved delivery man (id 2).

## 2. Incomplete (placeholders only)

- **Admin dashboard**: 4 stat cards hard-coded to `0`. Only the registration-approval table is real.
- **Delivery dashboard**: 4 stat cards hard-coded to `0` / `Rs. 0.00`. No data behind it.

## 3. Missing entirely

No migrations, models, controllers or views exist for any of these:

customers · products · parcels · parcel_items · warehouses · delivery_assignments · parcel_status_history · parcel_scan_events · delivery_attempts · payments · payment_transactions · delivery_man_settlements · expenses · notifications · audit_logs

Also missing: policies, barcode generation, label printing, scanning UI, Chart.js, PDF/Excel export, notifications, the Delivery Man management screens (list, edit, activate/deactivate, create), and the sidebar admin layout.

## 4. Bugs and risks found

| # | Problem | Impact | Fix stage |
|---|---|---|---|
| B1 | Profile, confirm-password, forgot-password, verify-email pages and 8 Breeze components use **Tailwind classes**, but Tailwind is not installed or compiled (the project uses Bootstrap) | Those pages render unstyled. This is the "missing CSS" issue | 10 (convert to Bootstrap) |
| B2 | `tailwind.config.js` imports `tailwindcss` / `@tailwindcss/forms`, which are not installed | Dead config, confusing | 10 (remove) |
| B3 | `AdminOnly` middleware checks the role only, not `is_active` / `status` | A deactivated admin with an open session keeps access | 3 |
| B4 | Deactivated users keep their existing session (checks only run at login) | Deactivating a Delivery Man doesn't log them out | 3 |
| B5 | Breeze "Delete account" is available to every user | Once parcels/payments reference a user, deleting them breaks history or fails on foreign keys | 3 (remove for staff; use deactivate) |
| B6 | `DatabaseSeeder` creates "Test User" with default role `delivery_man` and status `approved` | Running `db:seed` adds an active delivery man; no admin seeder exists | 2 |
| B7 | `welcome.blade.php` (Laravel default) is unused | Clutter | 10 |
| B8 | The git repository root is **`~/Desktop`**, pushed to `github.com/PramudithaB/Desktop`, not this project | Commits here also pick up every other Desktop project, and `.env` safety depends on the Desktop `.gitignore` | Before Stage 2 (your decision) |

## 5. Branding and product assets

Nothing exists inside this project: no logo, no product images, no product data. The real assets live elsewhere on this Mac:

| Asset | Location | Notes |
|---|---|---|
| Ceylon AG logo | `~/Desktop/ceylonag/public/images/logo.jpg` (1024×1024) | Green leaf + sun + fields circle. The `.png` there is really a JPEG |
| PESTO bottle photo | `~/Desktop/ceylonag/storage/app/public/products/k6jR…QR0.jpg` | Red/white 200 ml spray bottle, "100% Organic", "Made in Sri Lanka" |
| PESTO product record | `ceylonag` DB, `products` id 14 | SKU `CAM-01`, selling price Rs 1,890.00, dealer Rs 1,500.00, stock 90 |
| BEEVER label | `~/Downloads/Glossy Beever Spray Product Label.png` | BEEVER Spray, 100 ml, 100% organic, mint/almond/capsicum/lemongrass/garlic/basil oils, rat/cockroach/lizard/ant repellent |

**No BEEVER price or SKU exists anywhere.** Admin will enter these in Product Management; I won't invent them.

Brand colours in use: `--ceylon-green: #14532d`, `--ceylon-gold: #d4a72c`. Both match the logo (deep green + sun gold).

## 6. Implementation checklist by stage

### Stage 2: Database & models ✅ done 2026-12-14
- [x] Migrations: customers, products, warehouses, parcels, parcel_items, delivery_assignments, delivery_attempts, delivery_man_settlements, payments, parcel_status_history, parcel_scan_events, expenses, audit_logs, sequences, notifications
- [x] `users`: added `address`, `approved_at`, `approved_by`; existing columns kept
- [x] Money as `DECIMAL(12,2)`, handled in cents (`App\Support\Money`); unique `tracking_number`, `barcode`, payment `idempotency_key`, (`method`, `reference`); FKs and indexes; soft deletes on customers/products/parcels/expenses
- [x] `ParcelStatus` enum with allowed transitions: created, label_printed, at_warehouse, assigned, out_for_delivery, delivered, return_pending, returned_to_warehouse, cancelled. A failed attempt is recorded in `delivery_attempts`; the parcel moves to return_pending
- [x] Models + relationships + factories; `TrackingNumberGenerator` (`CAG` + yymmdd + 4-digit daily sequence, row-locked)
- [x] History, scan events and audit logs are append-only (updates/deletes throw)
- [x] Seeders: admin (only if none), Main Warehouse, PESTO, BEEVER (no price, so not sellable yet); B6 fixed
- [x] 16 new tests (46 total pass); migrations and rollback verified on MySQL
- Not added: a separate `payment_transactions` table. `payments` plus settlements plus audit logs already give the full transaction history, and a second ledger could drift out of sync

### Stage 3: Auth, roles, permissions ✅ done 2026-12-14
- [x] B3 fixed: `AdminOnly` also requires an active, approved account
- [x] B4 fixed: `EnsureAccountIsActive` runs on every web request and logs out deactivated/rejected users
- [x] B5 fixed: self-delete route, controller method and unused form removed. Profile now edits phone + address (role/status can't be changed there)
- [x] Policies: Parcel, Payment, DeliveryManSettlement, User, AuditLog, and Admin-only Customer, Product, Warehouse, Expense
- [x] Delivery Man scope `Parcel::assignedTo()`; `view` also allows parcels they attempted before (their history); `deliver` only while the parcel is with them
- [x] Payments: Delivery Men can't edit; Admins can't edit once a payment is in a settlement
- [x] `AuditLogger` service: logs login, logout, failed login, lockout, password reset, registration, approve, reject (never passwords)
- [x] Registration throttled (5 per IP per 10 min); password changes use the registration rule; security headers; session encryption on in `.env.example`
- [x] 20 new tests (66 total pass)
- Correction to B1: the profile page itself is Bootstrap. Only the auth partials and Breeze components still use Tailwind

### Stage 4: Parcels & barcodes ✅ done 2026-12-14
- [x] Admin sidebar layout (`x-admin-layout`, collapses to a slide-out menu on phones), Bootstrap Icons, shared components (status badge, stat card, flash, barcode)
- [x] `ParcelService`: returning customer matched by phone (any format, e.g. +94…), prices and totals worked out on the server, stock locked and checked, repeated product rows merged, discount/COD limits, all in one transaction
- [x] Parcel list: search (tracking no / name / phone), status tabs with counts, filters (date, Delivery Man, payment status, method), pagination, select-and-print labels
- [x] New/edit form with live totals and returning-customer lookup; products and amounts lock once the parcel leaves the warehouse or has a payment
- [x] Detail page: barcode, tap-to-call, payment summary, items, attempts, payments, combined status + scan timeline, cancel with reason (stock returned)
- [x] Code 128 barcode as inline SVG (`BarcodeService`), 4×6 in label (black only, quiet zone, COD box); first print moves the parcel to "Label Printed"
- [x] CSV export with the same filters (UTF-8 for Sinhala/Tamil; spreadsheet formula injection blocked)
- [x] Dashboard moved to the new layout with real counts
- [x] 22 new tests (88 total pass)
- Default delivery fee: `COURIER_DEFAULT_DELIVERY_FEE` in `.env` (currently 0)

### Stage 5: Warehouse & scanning
- [ ] Scan page (USB scanner = keyboard input, auto-submit on Enter)
- [ ] Camera scanning (`html5-qrcode`, falls back to manual entry)
- [ ] Receive at warehouse, warehouse stock list, awaiting-assignment list
- [ ] Bulk scan-to-assign to a Delivery Man with reassignment guard
- [ ] Return-to-warehouse scan

### Stage 6: Delivery Man mobile dashboard
- [ ] Real stats, assigned list, parcel detail, tap-to-call, maps link
- [ ] Scan to confirm parcel, delivered (with collection) / failed (reason + notes) flows
- [ ] Ownership enforced server-side

### Stage 7: Payments & COD settlements
- [ ] Payment records (COD, cash, bank transfer, online), partial payments, duplicate guard
- [ ] Settlement: Delivery Man submits → Admin verifies → Admin confirms
- [ ] Collection summaries

### Stage 8: Products & customers
- [ ] Product CRUD, image upload, SKU, stock, barcode, active toggle
- [ ] Customer CRUD, search, parcel history; auto-match customer by phone on parcel create

### Stage 9: Reports & notifications
- [ ] 12 reports with date filters; Excel (CSV) + PDF (`barryvdh/laravel-dompdf`)
- [ ] Database notifications + bell dropdown

### Stage 10: UI, responsive & security pass
- [ ] Sidebar admin layout, Chart.js dashboard, Bootstrap Icons
- [ ] Fix B1, B2, B7
- [x] Feature tests for TEST 1–8 from the stock brief (`tests/Feature/StockAcceptanceTest.php`)
- [ ] Responsive check at phone / tablet / desktop widths

## 7. New packages needed

| Package | Purpose |
|---|---|
| `picqer/php-barcode-generator` (composer) | Code 128 barcodes |
| `barryvdh/laravel-dompdf` (composer) | PDF reports |
| `chart.js` (npm) | Dashboard charts |
| `bootstrap-icons` (npm) | Icons |
| `html5-qrcode` (npm) | Camera barcode scanning |

Excel export will be CSV (opens in Excel), so no heavy spreadsheet library is needed unless you want real `.xlsx`.

---

# Stock Module: Bulk Upload, Unit Barcodes, Mandatory Printing, Warehouse, API

Brief received 2026-12-14. Inspection findings:

| Area | Current state |
|---|---|
| Stock tables | None. `products.stock_quantity` is a single counter (PESTO 88, BEEVER 0), lowered when a parcel is created |
| Barcodes | `BarcodeService` (Code 128 SVG) and the 4×6 parcel label exist and can be reused |
| Warehouse pages | None yet (courier Stage 5 was planned for *parcel* receiving) |
| API | None: no `routes/api.php`, no Sanctum, no API tokens |
| Excel | No spreadsheet library. PHP `zip` extension is present, so `.xlsx` can be read |
| Queues | `QUEUE_CONNECTION=database`, `jobs` table exists, but no worker is running |
| Upload limits | PHP `upload_max_filesize=2M`, `post_max_size=8M` (enough for ~20,000 CSV rows) |
| Reusable | Admin layout, status badges, stat cards, `SequenceGenerator`, `AuditLogger`, append-only trait, `Money` |

## Two kinds of "warehouse"
- **Stock units** (this module): individual PESTO/BEEVER bottles received from suppliers.
- **Parcels** (courier module): customer orders being delivered.

They share one sidebar section and one scan screen. The barcode prefix tells them apart: `STK…` is a bottle, `CAG…` is a parcel.

## Design
**One unit = one row.** `stock_units` holds the unit ID, waybill ID and barcode as three columns, each with a unique constraint.
- I'm not adding separate `stock_waybills`, `stock_barcodes` or `warehouse_stock` tables: each would be a 1:1 copy that could drift out of sync.
- The "In Warehouse" list is a filtered view of `stock_units`.

IDs are generated from row-locked sequences:

| ID | Format | Example |
|---|---|---|
| Batch | `BATCH-yyyymmdd-NNNN` | BATCH-20261214-0001 |
| Stock unit | `STOCK-NNNNNN` | STOCK-000001 |
| Waybill | `WAY-yyyymmdd-NNNNNN` | WAY-20261214-000001 |
| Barcode | `STK` + 7-digit unit number + check digit | STK00000018 |

The check digit catches misreads; the barcode uses no hyphen so it stays short and easy for scanners to read.

**Tables:** `suppliers`, `stock_import_batches`, `stock_import_rows`, `stock_units`, `stock_print_jobs` (each job is also its print history), `stock_movements` (append-only), `stock_scans`, `api_clients` (hashed tokens), `api_stock_syncs`, `api_stock_sync_items`.

**Lifecycle:**
- Import rows: `DRAFT → VALIDATED`, or invalid / excluded.
- Units: `SAVED_PENDING_PRINT → PRINTING → PRINTED_CONFIRMED → IN_WAREHOUSE → ALLOCATED → DISPATCHED`, plus `PRINT_FAILED`, `CANCELLED`, `DAMAGED`, `RETURNED_TO_WAREHOUSE`.
- Every change writes a `stock_movements` row.
- The Warehouse page and the API only ever list `IN_WAREHOUSE`, `ALLOCATED` and `RETURNED_TO_WAREHOUSE` units. Unprinted units return 404 there.

**Imports:**
- CSV and `.xlsx` (streamed with `openspout/openspout`, so large files use little memory), manual grid entry, and API.
- The same file can't be imported twice: its hash is stored with a unique constraint.
- The same API request can't be processed twice: idempotency key plus each item's external reference.
- Rows match a product by SKU, then by name. Unknown products are invalid rows; nothing is invented.
- Batches up to 2,000 units are saved immediately. Bigger ones run as a queued job, in chunks, with a progress bar. This needs `php artisan queue:work`.

**Printing:**
- The print page opens straight after saving.
- "Confirm print completed" is a separate button, recorded with user, time and label count.
- A cancelled or failed print returns units to pending, ready for another attempt.
- Reprints are logged.

## Stages
- [x] S1 Database and stock architecture ✅ done 2026-12-14
  - 11 tables: suppliers, api_clients, api_stock_syncs, api_stock_sync_items, stock_import_batches, stock_import_rows, stock_units, stock_print_jobs, stock_print_job_units, stock_movements, stock_scans
  - Enums with allowed transitions: `StockUnitStatus`, `ImportBatchStatus`, `ImportRowStatus`, `PrintJobStatus`, `StockScanType/Result`, `ApiSyncStatus`
  - `StockCodeGenerator`: batch, print-job, unit, waybill and barcode codes; ranges reserved in one locked step; Luhn check digit
  - `StockLedger`: the only way unit statuses change; all-or-nothing, chunked, writes movements in the same transaction
  - `StockUnit::warehouseVisible()` excludes every unprinted status; movements and scans are append-only; API tokens stored as SHA-256 only
  - Stock records Admin-only; 19 new tests (107 total pass); MySQL migrate + rollback verified
  - PESTO's counter (88) is untouched until the warehouse goes live (S6), so parcel creation keeps working meanwhile
- [x] S2 Bulk upload, template, column mapping and validation preview ✅ done 2026-12-14
  - Upload `.xlsx`/`.csv` (drag-and-drop, progress bar) or type rows in; Excel and CSV templates
  - Columns matched automatically by name (with synonyms); a mapping screen when they aren't
  - Each row checked: product (name or SKU), whole-number quantity, price, date (day-first), lengths; errors and warnings shown per row
  - Duplicates caught: same file uploaded twice, repeated rows in one file, a reference already turned into stock
  - Rows can be corrected (original value kept), excluded or included again; batch totals and status update each time
  - Nothing becomes stock in S2; "Save Bulk Stock" is shown but disabled until S4
  - 15 new tests (122 total pass)
- [x] S3 Unit IDs, waybill IDs and barcodes ✅ done 2026-12-14
  - `StockUnitIssuer`: validated rows → one unit per bottle (Stock ID, waybill, Code 128 barcode), status Pending Print, "created" movement, rows marked Imported; all-or-nothing, rows locked so none is issued twice, inserted in chunks of 500
  - Counters that fall behind the data (e.g. after restoring a backup) are moved forward and the save retried once, instead of reusing an ID
  - Misread barcodes (wrong check digit) are rejected before any lookup
  - Find unit page (scan or type a barcode, Stock ID, waybill or parcel number) and a unit detail page with barcode and full history
  - 11 new tests (133 total pass)
- [x] S4 Save bulk batch ✅ done 2026-12-14
  - "Save Bulk Stock" button (confirm dialog, double-click safe): batch row locked, must be Validated, rows re-checked just before saving
  - Up to 2,000 units (`STOCK_SYNC_UNIT_LIMIT`) saved in one transaction; bigger batches go to the `SaveStockBatch` job, 1,000 units per transaction, live progress bar
  - The job resumes without duplicates after a crash, runs once per batch (`ShouldBeUnique`), retries 3×; if it gives up, created units are Cancelled (history kept), batch Failed, file can be uploaded again
  - Saved batches show a Units tab (Stock ID, waybill, barcode); status Pending Print; still hidden from the warehouse
  - Verified with a real `queue:work` worker (2,500 units, throwaway SQLite DB); 11 new tests (144 total pass)
- [x] S5 Mandatory printing and confirmation, print history ✅ done 2026-12-14
  - "Print N labels" opens a print job (PRINT-yyyymmdd-NNNN) for up to 500 labels: units → Printing; label sheet opens with the print dialog
  - Label sizes: 50 × 25 mm sticker (default) or 4 × 6 inch, chosen at print time; one label per page
  - "CONFIRM PRINT COMPLETED" needs the label count and a tick; records user, time and count; units → Printed → In Warehouse
  - Print failed → units Print Failed, print again; Cancel → back to Pending Print; one open sheet per batch
  - Reprints (all or listed Stock IDs, with a reason) are logged as print jobs and raise print_count; no status change
  - Print history on the batch page; every step in the audit log; 13 new tests
  - Fixed: on MariaDB 10.4, five timestamp columns (print job opened, payment received, assignment, attempt, settlement submitted) auto-updated to server local time on every row update. Migration `200013` removes it; a unit test guards new migrations. No data was affected (tables were empty). 158 tests pass
- [x] S6 In Warehouse page, scanning, export ✅ done 2026-12-14
  - Stock now comes from labelled bottles: `StockAvailability` = bottles In Warehouse/Returned − bottles promised to open parcels; parcel creation checks the live figure; `products.stock_quantity` is a cached copy refreshed by the ledger and parcel changes
  - `php artisan stock:sync-counts` recalculates and audits; run on 2026-12-14: PESTO 88 → 0 (short by 2 for parcel CAG2612140002), BEEVER 0
  - In Warehouse page: per-product cards (on shelf, for parcels, available, packed, value, short/low/out-of-stock), search, filters, sort, CSV export (formula-safe); built on `warehouseVisible()` only
  - Scan page: Check and Receive modes, USB/Bluetooth scanner or camera (BarcodeDetector), beep, session list; every scan logged in `stock_scans`, including misreads and parcel labels
  - Mark damaged (with reason) on the unit page
  - 13 new tests (171 total pass)
  - Note: parcels that were delivered without bottles scanned into them keep their bottles reserved until packing-by-scan arrives (courier Stage 5)
- [x] S7 Secure external stock API ✅ done 2026-12-15
  - `routes/api.php` (v1): `POST /stock-batches`, `GET /stock-batches/{code}`, `/products`, `/stock`, `/stock/units`, `/stock/units/{code}`
  - Bearer tokens per API client (only a SHA-256 hash stored, shown once), permissions `stock:write` / `stock:read`, revoke, replace; rate limits 60/min per token and 120/min per IP
  - `Idempotency-Key` required on writes: same request replays the stored answer, a different request with the same key gets 409; an `external_reference` is never imported twice
  - All-or-nothing: any invalid or repeated item rejects the request with every problem listed; same validator as uploads; unknown products never created
  - Accepted stock is saved at Pending Print, owned by the Admin who created the client; read endpoints show only printed-and-confirmed bottles
  - Admin → Stock API: clients, sync history with request/response per call, docs page built from `docs/API.md`
  - 17 new tests (188 total pass)
- [x] S8 Admin dashboard redesign with Chart.js ✅ done 2026-12-15
  - `App\Services\DashboardMetrics`: period 7/30/90 days (default 30) compared with the period before; amounts summed in SQL, returned via `Money`
  - Key figures: parcels created, delivered, delivery success (delivered vs returned), delivered sales, money collected, cash with delivery men not yet handed in
  - Charts (Chart.js 4, loaded only on the dashboard): parcels per day (created vs delivered), money collected per day, open parcels by status, stock by product (available vs reserved)
  - Bottles by stage (waiting for labels → in warehouse → packed → dispatched, damaged), Needs attention list with links, top delivery men, recent parcels, registration requests
  - Chart data is hex-escaped JSON; canvases have text descriptions for screen readers; animations off when the device asks for reduced motion
  - 8 new tests (196 total pass)
- [x] S9 Security, performance, TEST 1–8 ✅ done 2026-12-15
  - `StockAcceptanceTest`: TEST 1–8 end to end through the Admin pages and the API (TEST 8: 2,003-line upload, 10,000 bottles via the queue, every line checked)
  - Guards: every `admin.*` route must have `auth` + `admin`, every `api/v1` route a token; page query counts must not grow with data
  - API: bodies over 1 MB refused (413), non-JSON refused (415)
  - Index on parcels (status, delivered_at) for the dashboard
  - `docs/DEPLOYMENT.md`: production `.env`, deploy commands, queue worker, backups
  - Checked: no unsafe output in pages, uploads limited to .csv/.xlsx in private storage, codes unique in the database, status not mass-assignable, unprinted scans refused
  - Open: 20 package advisories (`composer audit`, one high); patched versions fit current limits, update not yet approved
  - 11 new tests (207 total pass)

UI stays Blade + Bootstrap 5 + Vite, styled to feel like a modern SaaS dashboard. Switching to React would mean rewriting the existing screens.

## Decisions (2026-12-14)
- **Parcels and bottles are linked.** When packing a parcel, staff scan each bottle: the unit becomes `ALLOCATED` to that parcel, then `DISPATCHED` when the parcel goes out for delivery. Product stock counts come from `IN_WAREHOUSE` units instead of the old counter.
- **Opening stock starts from zero.** PESTO's old count of 88 (no barcodes) is set to 0 when units take over; the real count is uploaded through Bulk Stock Upload.
- **Label size** (questions skipped twice; recommended default used): chosen at print time, 50×25 mm by default (`STOCK_DEFAULT_LABEL_SIZE`).
- **Receiving** (same): confirming the print puts units In Warehouse. `STOCK_RECEIVE_ON_PRINT_CONFIRM=false` switches to scan-in (S6).

## Change (2026-12-15): bulk item registration, not stock management
Requested: no stock quantities, levels, availability, value, suppliers, purchases, stock reports or adjustments. Only bulk item registration → unique IDs → barcode and waybill → mandatory 4 × 6 label printing → In Warehouse.
- [x] One uploaded or API record = one item: Item ID `ITEM-000001`, Waybill ID `WAY-YYYYMMDD-000001`, Code 128 barcode `ITM` + 8 digits (check digit)
- [x] Removed: `products.stock_quantity` / `minimum_stock`, supplier, quantity, unit price and stock value fields, the `suppliers` table (migration `2026_12_15_200001`), `StockAvailability`, `stock:sync-counts`, Mark damaged, warehouse CSV export, `GET /api/v1/stock`, the dashboard stock cards. Parcels are no longer limited by stock
- [x] Save → the bulk label page opens by itself (all labels in one print), then **Confirm Print Completed** records the Admin and time and moves the items to In Warehouse
- [x] In Warehouse: only print-confirmed items; scan/search box; scanning an unprinted item says why it is not listed
- [x] Item API: `POST /api/v1/batches`, `GET /api/v1/items`, `/items/{code}`, `/batches/{code}`, `/products`; permissions `items:write` / `items:read`; Idempotency-Key + `external_reference` stop duplicates
- [x] URLs: `/admin/bulk-uploads`, `/admin/label-prints/{job}`, `/admin/items/{code}`. Internal table and class names still say `stock_*`
- [x] Earlier S1–S9 notes above describe the old stock design and are kept as history
- 197 tests pass

## Bulk Order Entry (2026-12-16)
- [x] Admin → Bulk Order Entry (`/admin/order-entry`): spreadsheet grid with the TransExpress columns (Order Number, Customer Name, Address, Order Description, Customer First/Second Phone No, COD Amount, City, Remarks). No file upload
- [x] Ctrl+V of Excel cells fills the grid from the clicked cell: tab-separated, quoted cells, empty cells keep their column, rows added as needed, header row skipped, extra columns reported (never dropped silently)
- [x] City suggested from the address (`App\Services\Orders\CityMatcher`, town list in `App\Support\SriLankaCities`): only when confident; otherwise blank with the possible towns in the City dropdown
- [x] Shared rules (`OrderRowChecker`) for the page and `POST /api/v1/orders`: required fields, Sri Lankan phones, COD as DECIMAL, unique order numbers (in the paste and already registered)
- [x] Save All Orders: one transaction, idempotent per page load, every order = one item (Item ID, Waybill ID, Code 128) → label sheet opens → Confirm Print Completed → In Warehouse
- [x] Order details on the 4 × 6 label, item page, In Warehouse (search by order number, customer, phone, city) and the item API
- [x] Migration `2026_12_16_100001`: batch `kind`, order columns on `stock_units` (unique `order_number`), `details` on rows; `product_id` now nullable
- 228 tests pass


## Warehouse → Shipping (2026-12-16)

- [x] Status `SHIPPING` added to the existing item status (`StockUnitStatus::Shipping`); only `IN_WAREHOUSE → SHIPPING` is allowed, there is no way back
- [x] Stored on the record: `print_confirmed_by` + `printed_at` (print confirmation), `shipped_by` + `shipped_at` (scan to Shipping); every move also in `stock_movements`, every scan (including refused ones) in `stock_scans` (type `ship`)
- [x] In Warehouse lists only order records (Bulk Order Entry / order API) in `IN_WAREHOUSE`, with Item ID, Waybill ID, customer, address, city, phone, order description, COD, barcode, status, print confirmed (when/who)
- [x] Scan to Shipping box: USB scanner as keyboard, Enter submits, box cleared and kept focused, scans queued in order; barcode, Item ID, Waybill ID or order number; row removed at once; refused: unknown or misread codes, already in Shipping (nothing changes), not printed/confirmed, other statuses, deleted records. Row lock in a transaction: a double scan moves it once
- [x] Shipping page `/admin/shipping`: search (barcode, Item ID, Waybill ID, order number, customer, phone), city filter, shipped-date range, 50 per page, newest first, moved at/by
- [x] Admin delete on In Warehouse and Shipping: confirmation dialog (tick box), Admin-only (policy + admin middleware), soft delete (status kept, history kept), `deleted_by`/`deleted_at`, audit `item.deleted` with the record's details and reason; the order number is released for re-entry (kept in `deleted_order_number`)
- [x] Removed the Excel/CSV upload page (`/admin/bulk-uploads/upload`) with its routes (create, store, manual, template, mapping), views, `SpreadsheetReader` and service methods; nav "Bulk Upload" removed; links now point to Bulk Order Entry. Saved batch pages (`/admin/bulk-uploads/{batch}`) stay
- [x] Bulk Order Entry without the 2,000-row cap: up to `STOCK_MAX_ORDER_ROWS` (20,000) in one save; only visible rows are drawn; repeated pastes are added after the existing rows and never overwrite filled cells; only changed rows are re-checked, in parts of 1,000; duplicates found across all rows; rows sent in parts and saved in one transaction (never queued); rows with errors can stay behind; a copy of unsaved rows is kept in the browser
- [x] Labels of big saves print in sheets of 2,000: confirming a sheet opens the next one
- [x] Migration `2026_12_16_200001`
- 233 tests pass

## Delivery outcomes: Returned, Rescheduled, Delivered (2026-12-17)

- [x] Statuses `RETURNED`, `RESCHEDULED`, `DELIVERED` added to `StockUnitStatus`; only `SHIPPING →` each of them, final here; one current status per parcel
- [x] Stored: `returned_at/_by`, `rescheduled_at/_by`, `delivered_at/_by` (migration `2026_12_17_100001`); every change in `stock_movements`; every scan in `stock_scans` (types `return`, `reschedule`); delivery confirmations audit-logged (`delivery.confirmed`)
- [x] Shipping page: Returned / Rescheduled mode buttons (mode stays on, also after a refresh in the same tab), scanner box (Enter submits, cleared and focused, scans queued), duplicate and wrong-status scans refused with a message; checkboxes, Select All, Mark as Delivered with a confirmation dialog (count and COD); all-or-nothing: if any selected parcel is no longer in Shipping nothing changes, so a second confirmation never counts twice
- [x] Pages: Returned `/admin/returned`, Rescheduled `/admin/rescheduled`, Successfully Delivered `/admin/delivered` (date, time, Admin; search, city, date range, 50 per page, totals)
- [x] Dashboard "Order deliveries": delivered parcels (overall and today), delivered COD in LKR (overall and today) = SUM(cod_amount) of DELIVERED order parcels with a confirmed print, read from the database on each load; In Shipping, Returned, Rescheduled counts; cards link to their pages
- 241 tests pass

## Label PDF download (2026-12-17)

- [x] Label page (opens after Bulk Order Entry is saved): **Print All Labels** and **Download All Labels (PDF)**, plus a PDF of every label of a batch on the upload page
- [x] PDF: 4 × 6 in pages (288 × 432 pt), one label per page, the same content as the print sheet (brand logo, deliver-to, COD, Code 128 barcode, Item ID, Waybill ID, order details); vector barcode bars at whole 203 dpi dots; file name `CeylonAG_Bulk_Labels_YYYY-MM-DD_HH-MM_<job>.pdf`; built without new packages (`App\Support\Pdf\PdfWriter`), 2,000 labels ≈ 1.5 s
- [x] Downloading or printing marks nothing as printed; only Confirm Print Completed moves orders to In Warehouse; downloads are audit-logged (`stock_print.pdf_downloaded`)
- [x] Print sheet: no blank last page, no margins, 100% scale

## Rescheduled scanner (2026-12-17)

- [x] Rescheduled page: scanner with **To Shipping** (`RESCHEDULED → SHIPPING`, stamps shipped_at/by) and **Return** (`RESCHEDULED → RETURNED`, stamps returned_at/by) modes; mode stays on (also after a refresh in the same tab) until the other is chosen
- [x] Only Rescheduled parcels are moved; duplicates, other statuses, unknown codes and misread check digits are refused with a message and change nothing; every scan logged in `stock_scans`, every move in `stock_movements`
- [x] Shipping and In Warehouse scanners still accept only their own parcels; the scanner card is one shared partial (`partials/scan-modes`)
- 253 tests pass

## Public homepage and parcel tracking (2026-12-17)

- [x] Homepage `/` (`public-home.blade.php`): hero, Track Your Parcel, How it works, Why Ceylon AG, About Us, Contact & support, footer; sections are partials in `resources/views/public/home/`, building blocks are `x-public.*` components; styles in `resources/css/public.css` (admin untouched); brand logo resized to 96/192 px WebP + JPEG
- [x] Tracking: `GET /track?id=` by Order ID or Waybill ID (`App\Services\Tracking\PublicTracking`), from the existing order records and `stock_movements`; works without JavaScript, in place with it
- [x] Shows only Order ID, Waybill ID, public status (Pending Print, In Warehouse, Shipping, Rescheduled, Returned, Delivered), progress steps and history dates (Sri Lanka time); never names, addresses, phones, COD, remarks, barcodes, Item IDs, batch codes or staff
- [x] Deleted, cancelled and unknown IDs give the same "not found"; IDs validated; `throttle:tracking` (20/min, 300/h per IP), at most 10 misses per 15 min and 40 different parcels per hour per visitor; responses `no-store` and `noindex`
- [x] Contact details only from `CEYLON_CONTACT_*` in `.env` (`config/ceylon.php`); none are shown until set
- 265 tests pass

## Riders, parcel assignment and finance (2026-12-17)

- [x] Migration `2026_12_17_200001_create_rider_assignment_and_finance_tables` (stock_units rider columns; rider_assignments, cod_collections, rider_settlements, rider_adjustments)
- [x] Riders page (`/admin/riders`): list, pending requests, approve / reject, edit, activate / deactivate, profile
- [x] In Warehouse scan requires an active rider; assignment stored with Admin and time; history in rider_assignments
- [x] Shipping / outcome lists: Rider and Assigned columns, Rider filter
- [x] Assign Parcels (`/admin/assign-parcels`): cards, riders today, parcel list with filters, reassign, per-parcel history
- [x] Rider area (`/delivery/...`): dashboard, My Parcels, Delivered / Returned / Rescheduled, My Money
- [x] COD collections: cash/other held by rider; LankaQR / bank / card need a reference and Admin verification
- [x] Differences flagged for review; charged shortfalls become adjustments; reversal instead of edits
- [x] Settlements: partial, capped at balance, idempotent, voidable; printable receipt and PDF
- [x] Finance overview, rider finance profile, collections, settlements, reports with CSV export
- [x] Tests: tests/Feature/Riders (19)
- [x] Sri Lanka time (Asia/Colombo) for "today", date filters, displayed times and dates in new IDs; stored times stay UTC (App\Support\LocalTime, $date->local())

## Rider payment handover, date filters and safe deletes

- [x] Handover form (Finance → Handovers, and each rider's financial history): rider, handover date and time (Sri Lanka), cash COD collected, handed over before, adjustments, outstanding now, amount received (typed by the Admin, never prefilled), method, reference, remarks, received by (logged-in Admin), Confirm Payment.
- [x] Partial payments: 50,000 owed − 30,000 received = 20,000 still owed; the rest can be received later as a new handover.
- [x] An amount above or below what is owed shows a warning and is refused by the server unless "confirm_difference" is ticked. The COD amounts are never changed.
- [x] Each handover is its own row (`rider_settlements`); duplicates are stopped by the form key, and by refusing a payment reference already used for that rider. A handover date in the future is refused.
- [x] Cancel handover (Admin, reason required): status "Cancelled" (stored as voided), the rider owes the amount again, and the row, receipt (marked CANCELLED) and audit log entry stay.
- [x] Rider financial history: owes now, collected / handed over / number of handovers / differences for the period, by payment method, daily collections, daily handovers, every handover with the receiving Admin and its times.
- [x] Date presets everywhere: Today, Yesterday, This week, This month, Last month, All time, Custom, Clear filters (Finance pages and reports; Delivered, Returned, Rescheduled, Shipping, In Warehouse and Assign Parcels lists). Each record is filtered by its own date (handovers by received_at, collections by collected_at, outcomes by their status time). The Assign Parcels cards and rider table follow the chosen dates; the outstanding report shows balances at the end of the range.
- [x] Finance page: total COD collected, total handed over, outstanding from riders, today's handovers, today's collections, and recent handovers (receipt and cancel).
- [x] Deletes are soft deletes with who, when and why: In Warehouse, Shipping, Returned, Rescheduled and unprinted Bulk Order Entry items (row and bulk, all-or-nothing). (Superseded below: Delivered parcels can now be deleted with a reason.) A parcel a rider handled needs a reason; its open assignment is closed as "deleted". Assignments themselves are not deleted (use Reassign).
- [x] Riders: delete only when the account has no parcel, assignment or money history (e.g. a mistaken registration; bulk for registration requests); otherwise deactivate. Admin accounts can't be deleted here.
- [x] Tests: `tests/Feature/Riders/RiderHandoverTest.php`, `tests/Feature/Riders/SafeDeleteTest.php`.

## Simplified Finance, Rider Payment, delete everywhere, date filters everywhere

- [x] Finance page shows two figures for the chosen dates (Today by default): **Collected Income** (handovers Admin confirmed, the main income; cancelled ones excluded) and **Actual Income** (COD collected from customers: collected or verified, never voided; returned and rescheduled parcels never count). A single line shows what riders still owe, with links to payments waiting for verification.
- [x] Rider Payment: searchable list of active, approved Delivery Men only; shows COD collected (cash), already handed over, remaining, and the status Pending / Partially Paid / Fully Paid. Admin types the amount received, payment date, method, optional reference and remark, then Save Payment; the page comes back with the rider selected and the new balance. A partial payment needs no extra step; more than owed must be confirmed.
- [x] Transaction history on the Finance page: date, rider, COD collected up to that payment, amount received, remaining balance, method, status, recorded by; search, rider, status and date filters; view, print and cancel (one or many, reason required). The old Handovers address redirects here.
- [x] Bulk toolbar (Select all, Deselect all, count, confirmation listing the records) on In Warehouse, Shipping, Delivered, Returned, Rescheduled, Assign Parcels, Saved batches, Riders, customer COD collections and the transaction history.
- [x] Delivered parcels can be deleted with a reason: the COD collection is voided first so Actual Income and the rider's balance are recalculated. Batches that never created items are deleted permanently; batches with items have them deleted (same rules) and are marked Cancelled. Riders without history are deleted permanently; riders with history are deactivated instead.
- [x] Date filters added to Saved batches (created date), Riders (activity counts in range), the rider's My Parcels (each list by its own status date) and My Money (collections by collected date, handovers by handover date).
- [x] Tests: `RiderHandoverTest` (scenarios 1-8, 10, 11), `SafeDeleteTest` (scenario 9 and delete rules).

## Rider-wise daily COD reconciliation

- [x] Warehouse release (already in place): an active, approved Delivery Man is chosen before scanning and stays selected; each scan moves In Warehouse → Shipping and records the rider, assigning Admin and time; duplicate scans and Admins as riders are refused.
- [x] Rider Reconciliation (`/admin/reconciliation`): choose a rider and the date parcels were given (Today, Yesterday or any past date). Shows assigned, awaiting delivery, Returned, Rescheduled, Delivered, COD of all assigned and COD of Delivered parcels, cash collected, paid directly to the company, received by Admin and still due.
- [x] Scanner with Returned / Rescheduled modes (mode remembered, Enter processes, USB scanners work): the parcel must be the selected rider's, given on the selected date, and still out; duplicates, other riders' parcels and other dates are refused with a clear message. Changes go through the status ledger with the Admin and time.
- [x] "Confirm remaining as Delivered": marks the parcels still out as Delivered and records their cash COD (the COD on each parcel) for any delivered parcel without a collection. Parcels the rider recorded keep their own collection, so nothing is counted twice.
- [x] A Rescheduled parcel sent out again starts a new assignment (same rider, source "reship") dated the day it goes out; the earlier assignment stays in its history.
- [x] Finance → Rider Payment: choose a rider and the date of assigned deliveries; shows the counts, Delivered COD total, previously received by Admin for that date, and the remaining amount due, with the status. Confirm Handover records the amount received now, handover date, method, reference and note. A handover can't exceed what is due (for the date and overall); corrections go through adjustments.
- [x] `rider_settlements.for_date` (migration `2026_12_18_100001`): the delivery date a handover is for. Collected Income still uses the handover date.
- [x] Tests: `tests/Feature/Riders/DailyReconciliationTest.php` (the 14-step workflow).

## Bulk order printing and Bulk Order History

- [x] Saving on Bulk Order Entry still opens that batch's label printing page straight away (one print job per batch, or per 2,000-label sheet).
- [x] Print Labels fixed: it used to print the embedded preview frame (blank or wrong page if the frame was still loading or the browser prints the parent page), and printed batches had no print button at all, only the PDF. It now opens the labels on their own page (`?print=1`), which opens the browser print dialog itself once the logo, barcodes and fonts are loaded, with a Print Labels button on the page in case the dialog is blocked.
- [x] Download PDF stays separate: one PDF, one 4 × 6 in page per label, in saved order, named with the date and job/batch code.
- [x] Printing, reopening or downloading never changes a status. Only Confirm Print Completed (Admin, date and time recorded, once) moves parcels to In Warehouse.
- [x] Print Labels for any saved batch: `GET /admin/bulk-uploads/{batch}/labels` (read only, audited as `stock_print.print_page_opened`).
- [x] Bulk Order History (`/admin/bulk-order-history`): every saved Bulk Order Entry batch with creator, parcels, labels confirmed, print status and where the parcels are now; filters for date presets, custom range, Admin, print status and search (batch, order number, Waybill ID, Item ID, customer); paginated with filters kept.
- [x] Batch details: print confirmations, parcels (all fields, search and status filter, deleted parcels kept and marked) and the batch's status history.
- [x] Tests: `tests/Feature/BulkOrderHistoryTest.php`.

## UI/UX redesign (same stack: Blade, Bootstrap 5, Vite)

- [x] `resources/css/ui.css`: design tokens (colours, radii, shadows, type) mapped onto Bootstrap variables; Inter (self-hosted via `@fontsource-variable/inter`); one definition per component (buttons, cards, tables, badges, forms, alerts, modals, dropdowns, tabs, pagination, empty/skeleton/loading states, toasts, filter bar). `app.css` keeps only shell and page layouts; old duplicate base rules removed.
- [x] Button hover fix: the green buttons set no hover/active text colour, so it fell back to the body colour (black). Every variant now defines normal, hover, active, focus and disabled colours; neutral buttons hover light grey, outline buttons tint; pointer and not-allowed cursors set globally.
- [x] Pagination uses Bootstrap 5 markup (`Paginator::useBootstrapFive()`); it was rendering Laravel's Tailwind markup.
- [x] `<x-filter-bar>`: one form at the top of each list page with date presets (Today … Last month, All, custom range; `period` or `from`/`to` pages), search, page-specific fields, Apply and Clear filters; presets keep the other filters; collapses into a Filters panel on phones. Used on Warehouse, Shipping, Returned, Rescheduled, Delivered, Assign Parcels, Riders, Bulk Order History (and batch details), Saved batches, Parcels, Finance, COD Collections, Reports, rider finance, Rider Reconciliation (rider + day), API submissions, and the rider Parcels and Money pages. The old `date-presets` partial is gone.
- [x] Grouped sidebar (Overview, Orders, Delivery, Money, Manage) with an active indicator; refined top bar and user menu.
- [x] `<x-ui-shell>`: session messages as toasts, a shared confirmation dialog (`data-confirm` on forms and buttons, `window.ui.confirm`) replacing every browser `confirm()`/`alert()`, and a page loading bar.
- [x] Status badges: soft pills with one colour per status from the status enums; stat cards use tone classes.
- [x] Tests: `tests/Feature/FilterBarTest.php`.
- [x] Sidebar fix: Bootstrap's `.offcanvas-lg` sets `background-color: transparent !important` on wide screens, which wiped the sidebar colour (white text on the light page). `<x-sidebar>` (shared by the Admin and Rider layouts) sets its colour with higher specificity; colours are variables (`--sb-*` in app.css). Sections: Overview, Orders, Delivery, Riders, Finance, Reports, Settings; links to routes that don't exist are no longer listed. Riders get the same sidebar on wide screens with only their own pages; phones keep the bottom tabs.
- [x] Dashboard date filter: Today (default), Yesterday, This week, This month, Last month, Custom (Start / End / Apply Filter) and Reset, at the top of the dashboard. One `Period` (Sri Lanka days, start and end included) drives every dated figure, filtered in SQL: Delivered count and COD by `delivered_at` (status Delivered only), Returned by `returned_at`, Rescheduled by `rescheduled_at`, In Shipping by `shipped_at` (still out; "out now" shown beside it), charts by created / delivered / collected date, top riders, and a new "Delivered in this period, COD not collected" attention item. Order parcels and Parcels-page parcels are added together in the charts (separate records, no double counting); money collected = Finance's counting COD collections + Parcels-page payments. Custom dates validated (Y-m-d, start not in the future, end ≥ start, ≤ 366 days); the last valid choice is remembered in the session. Cards link to their list page with the same dates. Test: `DashboardDateFilterTest`.
- [x] Production / Dokploy: `Dockerfile` (PHP 8.2-FPM Alpine + Nginx + Supervisor, port 8080, Composer `--no-dev`, Vite build in a Node stage), `.dockerignore`, `docker/` (nginx, php.ini, FPM pool, supervisord with one queue worker, entrypoint that caches config/routes/views/events and migrates only when `RUN_MIGRATIONS=true`), trusted proxies for Traefik, `CloudflareClientIp` (visitor IP only from Cloudflare ranges, `CLOUDFLARE_PROXY`), forced https URLs in production, secure cookies by default in production, `GET /api/health` (DB check, no details), `.env.production.example`, `.env.example` on MySQL, `docs/DEPLOYMENT.md`. Test: `ProductionReadinessTest`.
- [x] User role management: `/admin/users` (search, role/status/date filters), Admin ↔ Delivery Man through `UserRoleService` (own role and last active Admin protected, approval never skipped, blocked while a rider has parcels or money open), history in `audit_logs` (`user.role_changed`). No migration. Tests: `UserRoleManagementTest`.
- [x] Registration and role assignment: public registrations have role `pending` (migration `add_pending_role_to_users`), shown on the dashboard and at the top of `/admin/users`; an Admin assigns Admin (active at once) or Delivery Man (still needs Approve) through `UserRoleService::assign`, history `user.role_assigned`. Test: `RegistrationRoleAssignmentTest`.
- [x] Users created and managed by an Admin: `/admin/users/create` (role chosen, Delivery Man waits for approval unless ticked), view, edit, activate / deactivate and delete for every role through `UserAccountService` (own account and last active Admin protected; delete refused when any foreign key refers to the account). No migration. Test: `UserAccountManagementTest`.
