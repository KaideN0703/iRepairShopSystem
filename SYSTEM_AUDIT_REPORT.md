# iRepairLink — Complete End-to-End System Audit & Business Workflow Report

**Audit Date:** December 5, 2026  
**Audited Repository:** `/home/kaiden/Documents/RepairShopSystem`  
**Audit Scope:** Full-stack architectural, business-workflow, database, security, RBAC, inventory, financial, warranty, reporting, and UI/UX evaluation (audit-first — zero production or application code modified).  
**Environment & Source-of-Truth Stack Verification:**
- **Framework & Runtime:** Laravel `^13.17`, PHP `8.5.11` CLI (`composer.json` requires `^8.3`), Blade, Alpine.js `^3.17.5`, Tailwind CSS `^4.0.0`, Vite `^8.0.0`, PHPUnit `12.5.12`.
- **Important Stack Discrepancies vs. Project Brief:**
  - **RBAC:** `spatie/laravel-permission` is **not installed**. Authorization is implemented via custom `RolePermission` (`app/Models/RolePermission.php`), `User::ROLES` (5 staff roles: `Administrator`, `Shop Manager`, `Technician`, `Inventory Staff`, `Cashier`), and 6 Laravel Policies (`app/Policies/*`). Customers do not have `User` accounts.
  - **PDF Generation:** `barryvdh/laravel-dompdf` is **not installed**. Receipts, invoices, quotations, and handover acknowledgments use browser-printable Blade views (`window.print()`).
  - **Database:** `.env` specifies `DB_CONNECTION=mysql` (`APP_ENV=local`), **however** `config/database.php:20-45` contains a dynamic PDO fallback that silently switches to `sqlite` (`database/database.sqlite`) if MySQL is unreachable during local boot. Automated tests (`phpunit.xml:26-27`) run on isolated `sqlite :memory:`.
- **Testing Boundaries:**
  - **Backend / HTTP / Database / Blade HTML Rendering:** Automated via PHPUnit (`121` existing tests + `5` new end-to-end audit test methods in `tests/Feature/SystemAuditEndToEndTest.php`, totaling `126` tests, `1,727` assertions).
  - **Real Browser Automation (Chromium/Playwright):** **Unavailable** in this environment (neither `chromium`, `google-chrome`, nor `playwright` is installed). Client-side JavaScript, Alpine.js state, CSS responsive/dark-mode behavior, and visual ergonomics were verified via static source inspection of `resources/views/**`, `resources/js/app.js`, and `resources/css/app.css` and are explicitly distinguished from executed HTTP tests below.

---

## 1. Executive Summary

### Overall Condition
The system has a **substantially built, modern core repair architecture**—most notably the recent `RepairOrder` + multi-job `RepairTicket` model (`REP-YYYY-...` parent order with independent `JOB-{order}-{n}` per-device tracking), pessimistic row locking on stock and claim operations, PSGC Philippine address integration, OTP-gated inquiry conversations, and idempotency keys (`intake_key`, `repair_operation_key`). All **121 existing automated tests pass**.

However, **the system is NOT ready for live daily repair shop operations or production deployment tomorrow.** End-to-end testing and forensic code inspection uncovered **multiple critical security vulnerabilities, broken customer/staff communications, inventory-to-billing disconnects, bypassed quality-checking rules, fabricated/inconsistent financial reports, and fragmented Cashier UX**:

1. **Critical Security & Data-Leak Blockers:**
   - **Private repair photos are publicly accessible** via a path-normalization bypass (`GET /storage/./repair-photos/<file>` in `routes/web.php:223-241`) and physically stored inside webroot (`public/repair-photos/` + symlinked `public/storage/repair-photos/`), bypassing authentication on any non-Apache server.
   - **Customer Portal (`/track`) has zero second-factor verification and no rate limiting** (`CustomerPortalService.php:53-67`, `routes/web.php:56`). Anyone who enumerates a legacy `RS-xxxx` ticket (or obtains a `REP-` link) can **approve/decline quotations**, send messages, view private photos, and overwrite published reviews.
   - **Deactivated staff accounts retain full access** on existing sessions (`bootstrap/app.php`, `AdminController.php:226-232`).
   - **Technician RBAC cost-price leak:** `POST /parts/scan` JSON (`InventoryController.php:553-554`) and `GET /parts` HTML (`parts.blade.php:25-26`) expose confidential `cost_price` and `markup_percent` to Technicians.
   - **Plaintext SMTP `mail_password`** is stored unencrypted in `shop_settings`, exported in backups, and injected into every staff Blade layout (`AppServiceProvider.php:126,157`).
   - **Privilege escalation path:** `UserPolicy` (`app/Policies/UserPolicy.php`) never checks `isAdministrator()`, allowing any role granted `Users and roles` to promote themselves to Administrator.
2. **Critical Functional & Operational Failures:**
   - **Ready-for-Pickup customer email template is broken** (`RepairStatusUpdatedMail.php:23` checks lowercase `'Ready for pickup'` against `'Ready for Pickup'`), so customers never receive pickup-ready subjects or instructions.
   - **Staff-to-customer reply emails send broken links** (`CustomerReplyMail.php:27` sends `JOB-X-1`, which `CustomerPortalService::findReference()` explicitly rejects with "not found").
   - **"Use for Repair" from `/parts` always fails with 404** (`parts.blade.php:675` submits numeric `id` to `/repairs/{ticket_number}/parts`).
   - **Cancelled / Unrepairable repairs permanently trap consumed inventory** (`cancelTicket()` and `updateStatus(..., Unrepairable)` never return `RepairTicketPart` stock and immediately lock `performRepair`).
   - **Quality Checking (`Testing`) can be completely skipped** (`In Progress` / `On Hold` / `Waiting for parts` → `Ready for Pickup` directly in `RepairTicket::STATUS_TRANSITIONS:153-162`).
   - **Revenue & Analytics reports are fabricated/disconnected** from settled invoices (`ReportAnalyticsService.php:47-68, 521-526` uses pre-seeded `monthly_revenues` and hardcoded Q1–Q4 constants).
   - **Warranty claims are flat text logs** (`Open`/`Resolved`) with no linked ₱0.00 warranty rework job, no part tracking, and broken sidebar navigation for Technicians and Managers.
   - **Cashier checkout is split across two incompatible UIs** (`/invoices/{id}` vs `/repair-orders/{id}`), and `/repair-orders/{id}` lacks a change calculator, itemized breakdown, print/email receipt buttons, and pre-filled customer names.

---

## 2. Existing Workflow (As Currently Implemented)

The application currently implements the following end-to-end flow across **5 staff roles** (`Administrator`, `Shop Manager`, `Technician`, `Inventory Staff`, `Cashier`) and an **unauthenticated public Customer Portal**:

1. **Pre-Visit Inquiry (Optional):**
   - Customer submits an inquiry on `/` or `/track` (`POST /track/inquiries` → `InquiryController::store`). Creates an `Inquiry` (`INQ-YYYY-XXXX`) + initial `InquiryMessage` + permanent bearer token link (`/inquiry/c/{token}`). Walk-ins skip this completely.
   - Staff (Admin, Manager, Technician, Cashier) reply in `/inquiries`. Customers authenticate via token link or Email + 6-digit OTP (`/track?ref=INQ-...`).
   - Staff convert an inquiry to a repair order via modal (`POST /inquiries/{id}/convert`) or full intake (`/repairs/create?inquiry_id=...`).
2. **Customer Registration & Device Intake:**
   - Performed **only by Technician or Administrator** (`RepairTicketPolicy::create`). Cashiers and Managers cannot intake devices or register customers.
   - Single-step intake (`/repairs/create`, `POST /repairs`) creates/reuses one `Customer` (requiring Name, Mobile, Email, and PSGC Address), creates one `RepairOrder` (`REP-YYYY-<12-char ULID>`), and creates `1..25` independent `RepairTicket` rows (`JOB-{order_id}-{n}`), one per physical device, each also writing a shadow `RepairTicketDevice` row and `DeviceRepairHistory`.
   - *Shortcut quirk:* Entering `agreed_estimate` + checking `estimate_agreed` at intake bypasses `Received` → `Diagnosing` → `Awaiting Customer Approval` and jumps straight to `Awaiting Technician Assignment` with an auto-approved Quotation v1.
   - *Legacy/unsafe route:* `POST /repairs/quick` (`quickStore`) still exists and creates customers with hardcoded phone `09170001234` and no `intake_receipt`.
3. **Technical Diagnosis:**
   - Any Technician opens `JOB-{order}-{n}` (`/repairs/{ticket_number}`) while `technician_id === null`, records `findings`, `recommended_repair`, and `customer_explanation` via `PATCH /repairs/{ticket}/details` (auto-transitioning `Received` → `Diagnosing` and recording `diagnosed_by_user_id` / `diagnosed_at`).
4. **Quotation & Customer Approval:**
   - Technician submits `POST /repairs/{ticket}/quotations` (free-text `parts_summary`, manual `parts_cost`, `labor_cost`, `service_fee`, `discount`). Does **not** deduct inventory. Moves device to `Awaiting Customer Approval`.
   - Customer approves or declines per device via `/track?ref=REP-...&device={id}` (`Customer Portal`), OR Technician/Manager/Admin records `Staff Assisted` approval/decline (`POST /repairs/{ticket}/quotations/{id}/decision`).
   - Approved device moves to `Awaiting Technician Assignment` (or `In Progress` if already assigned) and syncs an `Invoice` based strictly on the approved quotation totals. Declined device moves to `Estimate Declined` (or reverts to prior approved version if declining a revision).
5. **Technician Assignment / Claim:**
   - Manager or Admin assigns a technician (`POST /repairs/{ticket}/assign`) via `/assignments`, `/repairs`, or the ticket modal; OR any active Technician self-claims (`POST /repairs/{ticket}/claim`). Moves device to `Assigned`.
   - Reassignment requires a non-empty `reason` and closes the prior `RepairAssignment` row (`Reassigned`).
6. **Repair Execution & Inventory Consumption:**
   - Assigned Technician moves device `Assigned` → `In Progress` (and optionally `On Hold` or `Waiting for parts`).
   - Technician consumes parts via `POST /repairs/{ticket}/parts` (locked with `lockForUpdate()`, checks stock, creates `StockMovement` `used` + `RepairTicketPart` snapshot). Unused parts can be returned (`DELETE .../parts/{id}` → `returned`); DOA parts logged via `POST .../parts/damaged` (`damaged`, unbilled).
   - If additional problems arise, Technician creates Quotation v2 (`revision_reason` required) → returns device to `Awaiting Customer Approval` and blocks further repair/parts until customer decides.
7. **Quality Checking & Completion:**
   - Intended stage `Testing` (`Quality Checking`) exists in `STATUS_TRANSITIONS`, **but is optional in backend enforcement**—Technician can jump directly from `In Progress` / `On Hold` / `Waiting for parts` to `Ready for Pickup` by ticking a single `quality_checked` boolean and entering `work_performed`.
8. **Payment & Partial/Full Device Release:**
   - Cashier/Admin views `/dashboard` or `/invoices` and either opens `/invoices/{invoice_number}` (single-device view) OR `/repair-orders/{reference_number}` (multi-device partial payment & partial release view).
   - Payment requires full payment of selected Ready-for-Pickup devices (no deposits/partial per-device payments), records `RepairOrderPayment` + updates each `Invoice` to `Paid`, increments `MonthlyRevenue`.
   - Release requires `Paid` status (or return outcome: `Cancelled`, `Estimate Declined`, `Unrepairable`), recipient name, and `identity_confirmed`. Creates `RepairOrderRelease`, sets `released_at` (and `status = Released` for fixed devices, preserving return status for unfixed devices), and auto-creates a `Warranty` for fixed devices.
   - `RepairOrderService::summary()` derives overall order status (`Received`, `In Progress`, `Partially Ready`, `Ready for Pickup`, `Partially Released`, `Completed`, `Closed`, `Cancelled`).
9. **After-Sales (Warranty & Customer Reviews):**
   - `Warranty` covers `warranty_days` (default 90 days). Technicians/Admins file `WarrantyClaim` text logs; only Admins toggle `Open` ↔ `Resolved`.
   - Released devices become eligible for 1 customer review + up to 3 photos on `/track`, immediately published to `/` and `/customer-reviews` with no staff moderation controls.

---

## 3. Recommended Workflow (Realistic, Simpler & Safer)

To make iRepairLink frictionless for daily counter/bench use while closing operational gaps:

1. **Streamlined Counter Intake (Optional Inquiry → Single-Screen Intake):**
   - Allow Front Desk / Cashier (or Technician, per shop policy) to perform intake in a **unified search-or-create** customer field (eliminating the destructive New/Existing mode toggle).
   - Make **Email optional** for walk-in customers (fallback to SMS/printed QR slip) and **default PSGC Region/City to the shop's city** from `ShopSetting` so walk-in intake takes <30 seconds.
   - Print a **compact QR code** on `repairs/order-receipt.blade.php` encoding `/track?ref=REP-...` so customers never mistype a 21-character ULID.
   - Remove unsafe `POST /repairs/quick` and dead `CustomerPortalController::submitInquiry()`.
2. **Connected Diagnosis → Catalog-Aware Quotation → Verified Approval:**
   - Merge diagnosis findings into a single flow so technicians don't re-enter `findings`/`recommended_repair` twice across tabs.
   - Let technicians pick reference parts from inventory during quoting (live stock badge, **no deduction**) so `parts_cost` and availability warnings are accurate before quoting.
   - Require **customer verification** (`mobile_last4` or email OTP) on `/track` before exposing photos or accepting quotation decisions/reviews. For `Staff Assisted` approvals, capture **approval channel** (`Walk-in Counter`, `Phone Call`, `SMS/Messenger`) and prevent a Technician from silently self-approving without Manager/Counter confirmation or customer signature/proof (confirm policy with client).
3. **Zero-Friction Assignment Continuation:**
   - When a diagnosing technician submits an estimate, allow a **"Diagnosing technician continues repair"** preference (auto-assign or 1-click "Start Repair" on approval when enabled) while preserving Manager override/reassignment and Technician self-claim for shared queues.
4. **Enforced Quality Checking + Clean Inventory Reconciliation:**
   - Enforce `In Progress` → `Testing` (`Quality Checking`) → `Ready for Pickup` on the backend, recording a lightweight pass/fail checklist (original issue resolved, power/charging, display/touch, audio/connectivity) and `quality_checked_by_user_id`. Failed QC explicitly returns device to `In Progress` with failure reason.
   - Block cancelling or marking a ticket `Unrepairable` while `RepairTicketPart` rows remain attached—require explicit disposition (`Return unused to stock` vs `Write off as damaged/consumed`) in one atomic step.
   - Reconcile consumed `RepairTicketPart` rows on the invoice view (flagging any variance vs. quoted `parts_cost` before Ready for Pickup).
5. **Unified Cashier Counter Workspace:**
   - Consolidate Cashier checkout onto **`/repair-orders/{order}`** for both single-device and multi-device orders—upgraded with itemized line-item breakdowns, live change calculator, auto-checked single eligible device, pre-filled customer name, print & email receipt buttons, signature capture, and submit-locking.
   - Display the exact 4-figure order summary matching real counter operations: **Combined Estimates**, **Payment Received**, **Approved Unpaid Charges** (including in-progress approved devices), and **Pending Approval**.
6. **Closed-Loop Warranty Rework & Moderation:**
   - Allow approved warranty claims to spawn a linked **₱0.00 Warranty Rework Job** (`warranty_claim_id` FK, `warranty_replacement` stock movement tracked as shop warranty cost, zero duplicate billing).
   - Add Hide/Restore moderation controls to `/reviews` and stop customer edits from clearing hidden moderation status.

---

## 4. Module-by-Module Operational Audit Summary

| # | Audit Area | Operational Verdict | Key Strengths | Critical Gaps |
|---|---|---|---|---|
| 3 | **Customer Inquiry** | **PARTIAL** | Clean separation from repairs; honest "From ₱" / post-diagnosis pricing; OTP anti-enumeration; atomic conversion with photo carryover | `generateReferenceNumber()` race; O(N) full-table customer scan + PH phone mismatch (`09` vs `+639`); tokens never expire & OTP rotates/breaks email links; no UI to close/filter inquiries; replies reopen `CLOSED` inquiries |
| 4 | **Customer Registration** | **PARTIAL** | Integrated into intake (no extra pre-step); strong PSGC hierarchy; Cashier/Inventory blocked by policy | No DB unique index on email/phone; `update()` has zero duplicate checks & wipes secondary addresses; intake silently overwrites existing customer on match; `quickStore` creates fake phone `09170001234`; mandatory email blocks email-less walk-ins |
| 5 | **Device Intake** | **PARTIAL** | True 1-order-to-many-devices (`REP-` → `JOB-`); `intake_key` idempotency; immutable `intake_receipt` snapshot; atomic rollback on failure | No QR code on order intake receipt; `quickStore` leaves `intake_receipt` null; intake can bypass diagnosis via instant approved estimate; high click/scroll count for 3 devices (non-sticky submit aside) |
| 6 | **Technical Diagnosis** | **PARTIAL** | Separates `problem_description` from `findings`/`customer_explanation`; tracks `diagnosed_by_user_id`/`diagnosed_at`; labor-only supported | Duplicate data entry between Diagnosis & Quotation tabs; `uploadPhoto()` overwrites single slot per stage & orphans old files on disk; no dedicated `diagnostic` photo stage; `updateDetails` silently transitions `Received -> Diagnosing` without event |
| 7 | **Quotation & Approval** | **PARTIAL** | Versioned quotations (`v1`, `v2`); revisions require reason & re-approval; zero-cost justification enforced; partial approval per device works cleanly; declining revision preserves prior approved version | Technician can self-approve own quotation (`Staff Assisted` hardcoded with no channel/proof); no catalog part lookup/stock check during quoting; portal approvals lack 2nd-factor auth |
| 8 | **Technician Assignment** | **PARTIAL** | Individual device assignment; `lockForUpdate` prevents double claim; reassignment requires reason & logs history; unauthorized roles blocked | Diagnosing tech forced through extra assignment/claim step after approval; `active_repairs_count` omits `Unrepairable`; `/staff/technicians` counts `'Ready for pickup'` (lowercase `p`) as `0`; inline select auto-submits without confirm |
| 9 | **Repair Workflow & Transitions** | **PARTIAL** | Backend transition map enforced; per-device status independent; order status derived automatically; supports `Waiting for parts`, `On Hold`, `Unrepairable`, `Cancelled`, `Estimate Declined` | **Quality Checking (`Testing`) can be bypassed** (`In Progress` / `On Hold` / `Waiting for parts` → `Ready for Pickup`); `updateDeviceStatus()` bypasses `STATUS_TRANSITIONS` & QC; `RepairStatusUpdated` dispatched inside `DB::transaction` in 5 methods; dual multi-device models (`RepairOrder` + legacy `RepairTicketDevice`) |
| 10 | **Inventory Integration** | **FAIL** | Quotation does NOT deduct stock; `lockForUpdate` + `operation_key` prevents double deduction & negative stock; supports `used`, `returned`, `damaged`, stock counts, price history | **Technicians leak `cost_price`/`markup_percent`** via `/parts/scan` & `/parts`; **`Use for Repair` from `/parts` 404s** (numeric ID vs `ticket_number`); **Cancelled/Unrepairable traps attached parts**; `Invoice` ignores actual consumed `RepairTicketPart` when quote exists; `SupplierController::storePurchase()` non-atomic & clobbers `0%` markup; `StockCountService::finalizeCount()` double-finalization race |
| 11 | **Quality Checking** | **FAIL** | `Testing` status and `quality_checked` boolean exist; `Ready for Pickup` -> `In Progress` rollback allowed | `Testing` stage can be bypassed completely; no structured test checklist or failed-QC reason tracking; `quality_checked_by_user_id` not stored separately; legacy non-`JOB-` tickets don't require `quality_checked` at all |
| 12 | **Customer Portal & Notifications** | **FAIL** | Single `REP-` reference tracks all devices independently; internal notes/costs/IMEI hidden; cross-customer IDOR on `?device=` & photo IDs blocked | **Unverified reference-only portal** (no phone last-4/OTP, no throttle on `/track`); **private photos exposed** via `/storage/./repair-photos/` & `public/repair-photos/`; **Ready-for-Pickup email broken** (`'Ready for pickup'` casing); **`CustomerReplyMail` sends broken `JOB-` URL**; global shared `is_read` notifications; `notification_channel=None` ignored by several mailers |
| 13 | **Invoices, Payments & Cashier** | **PARTIAL** | Prevents duplicate payments & negative/short tenders; partial payment across devices in an order works; paid invoices locked; change calculated accurately | Split UX (`/invoices/{id}` vs `/repair-orders/{id}`); `order.blade.php` lacks change calculator, itemization, print/email receipt, pre-filled recipient; Cashier can view unreleased orders via `RepairOrderController`; `HandlePaymentRecorded` skips `AuditLog` for order payments; no deposits/partial single-device payments; `summary()['balance']` omits approved unpaid in-progress devices |
| 14 | **Device Release** | **PARTIAL** | Enforces payment settled (or return outcome); prevents double release; partial pickup leaves siblings active; records `released_by`, `released_at`, recipient, accessories; portal updates immediately | `order.blade.php` lacks signature pad & submit-locking; order handover sends no staff `SystemNotification` and uses unbranded generic email; unfixed single-device returns without `RepairOrder` cannot use `InvoiceController::releaseDevice` |
| 15 | **Warranty & After-Sales** | **FAIL** | Auto-created on fixed release (not on returns); links claim to original ticket/warranty; review eligibility strictly enforces `Released` + resolved custody; GD strips photo EXIF | Claims create **no linked ₱0.00 rework job** (risk of duplicate billing); off-by-one expiration (`days <= 0` expires on final day); non-atomic `WC-###` numbering; empty `()` device label in dropdown; sidebar missing Warranty link for Tech/Manager; zero customer portal warranty view; reviews auto-publish with **zero moderation controls** & edit self-unhides |
| 16 | **User Roles & RBAC** | **FAIL** | Clear 5-role separation (`Admin`, `Manager`, `Technician`, `Inventory Staff`, `Cashier`); strict policy coverage on core CRUD | **Deactivated users stay logged in**; **`UserPolicy` privilege escalation** if `Users and roles` toggled; Manager sidebar dead-code hides 6 permitted modules; Cashier sees all orders on `/repair-orders/{id}`; hardcoded role checks silently override editable `role_permissions` matrix |

---

## 5. End-to-End Test Results (Scenarios A–L + Automated Suite)

**Executed Command:** `php artisan test --compact`  
**Isolated Test Suite Results:** **126 passed, 0 failed, 1,727 assertions** (121 pre-existing tests + 5 new end-to-end audit test methods in `tests/Feature/SystemAuditEndToEndTest.php`).  
*Note: Where an audit test asserted the presence of a bug (confirming broken behavior), the business scenario status below is accurately marked **`FAIL`** or **`PARTIAL`**.*

| Scenario | User Role(s) | Expected Result | Actual Result | Status | Evidence | Related Files |
|---|---|---|---|---|---|---|
| **Baseline Suite (121 tests)** | All roles | Existing automated suite passes cleanly | 121/121 passed (1,554 assertions) in ~14s | **PASS** | `php artisan test --compact` | `tests/Feature/*.php`, `tests/Unit/*.php` |
| **Scenario A: Standard single-device repair** | Tech, Customer, Manager, Cashier | Full lifecycle from intake → diagnosis → quote → approve → assign → repair + part deduction → QC → notify → pay → release → warranty → portal update | Core flow executes end-to-end, stock deducts accurately (`-1`), invoice paid (`₱2,500`, change `₱500`), warranty created, portal shows `Released`. **However**, Ready-for-Pickup email subject fails due to `'Ready for pickup'` casing bug and QC stage can be bypassed | **PARTIAL** | `SystemAuditEndToEndTest::test_scenario_a_standard_single_device_repair_end_to_end` + probe #5 | `RepairTicketService.php`, `InvoicePaymentService.php`, `RepairStatusUpdatedMail.php:23` |
| **Scenario B: 3 devices under 1 reference (Uploaded Image Simulation)** | Tech A/B/C, Manager, Cashier, Customer | 1 customer, 1 `REP-` reference, 3 devices (iPhone 12 ₱2,500 Paid/Released; Samsung Tablet ₱1,500 In Progress/Unpaid; ASUS Laptop ₱500 Awaiting Approval). Accurate combined estimates (₱4,500), paid (₱2,500), approved unpaid (₱1,500), pending (₱500), overall active | 1 `REP-` reference tracks all 3 devices independently with different techs/statuses/quotes; `Partially Released` (`1 of 3`); portal shows all 3 devices. **Gaps:** `summary()['balance']` returns `₱0.00` instead of showing `₱1,500` approved unpaid charges; portal lacks order-level financial breakdown; `repair-orders.pay` skips global `AuditLog` | **PARTIAL** | `SystemAuditEndToEndTest::test_scenario_b_c_d_multi_device_order_matches_three_device_simulation` | `RepairOrderService.php:25-47`, `HandlePaymentRecorded.php:22-33`, `portal/track.blade.php:425-478` |
| **Scenario C: Partial approval** | Customer, Manager, Tech | Approve 2 devices, decline 1; declined device blocked from assignment/repair without affecting siblings | Approved devices proceed; declining ASUS Laptop sets only Laptop to `Estimate Declined`, Manager assignment returns `403`, Tablet remains `In Progress` | **PASS** | `SystemAuditEndToEndTest::test_scenario_b_c_d_multi_device_order_matches_three_device_simulation` | `RepairTicketService.php:682-708`, `RepairTicketPolicy.php:129` |
| **Scenario D: Partial pickup** | Cashier, Customer | Pay & release 1 finished device while 2 remain active; order stays open (`Partially Released`) | Cashier pays & releases iPhone 12 only; `RepairOrderRelease` links only iPhone; order stays `Partially Released`; Tablet stays `In Progress`; portal updates immediately | **PASS** | `SystemAuditEndToEndTest::test_scenario_b_c_d_multi_device_order_matches_three_device_simulation`, `MultiDeviceRepairOrderTest` | `InvoicePaymentService.php:328-396`, `RepairOrderService.php:76` |
| **Scenario E: Technician reassignment** | Tech A, Tech B, Manager | Claim/assign Tech A; reassign without reason rejected; reassign with reason transfers ownership, blocks Tech A, preserves history | Duplicate claim rejected; missing reason fails validation (`reason`); valid reassignment closes old assignment (`Reassigned`), creates new `Active` assignment, Tech A receives `403` on repair actions | **PASS** | `SystemAuditEndToEndTest::test_scenario_e_f_g_h_i_j_k_l_business_rules_and_audit_probes` | `RepairTicketService.php:725-854`, `RepairTicketPolicy.php:115` |
| **Scenario F: Insufficient inventory & last-stock race** | Tech A, Tech B | Prevent negative stock when qty > stock or 2 techs compete for last unit (`stock = 1`); support `Waiting for parts` | Tech A consumes last unit (`stock = 0`); Tech B blocked with validation error, stock stays `0`; `Waiting for parts` status transition succeeds. **Gap:** `/parts` "Use for Repair" modal returns `404`; `lockForUpdate` ignored if running on SQLite | **PARTIAL** | `SystemAuditEndToEndTest::test_scenario_f_and_l_two_technicians_competing_for_last_stock_and_portal_unverified_decision` + probe #3 | `InventoryService.php:198-230`, `staff/parts.blade.php:675`, `config/database.php:20-71` |
| **Scenario G: Labor-only repair** | Tech, Cashier | Repair without parts completes, pays, releases with 0 stock movements; zero-cost requires justification | Labor-only (`₱800`) completed/paid/released with `0` `StockMovement` rows; `₱0.00` quote without reason rejected (`zero_cost_reason`) | **PASS** | `SystemAuditEndToEndTest::test_scenario_e_f_g_h_i_j_k_l_business_rules_and_audit_probes` | `RepairTicketService.php:472-478`, `WarrantyService.php:24-26` |
| **Scenario H: Revised quotation** | Tech, Customer | Additional issue requires `revision_reason`, moves ticket back to `Awaiting Customer Approval`, blocks repair until decided | Missing `revision_reason` rejected; valid v2 moves status to `Awaiting Customer Approval` and blocks `In Progress` (`status` error) until customer decides | **PASS** | `SystemAuditEndToEndTest::test_scenario_e_f_g_h_i_j_k_l_business_rules_and_audit_probes`, `CompleteRepairWorkflowRestructureTest` | `RepairTicketService.php:460-540, 921-927` |
| **Scenario I: Unsuccessful repair, decline, cancellation** | Tech, Manager, Cashier | Unrepairable/Cancelled/Declined can be returned without being marked `Released` or creating warranty; consumed parts accounted for | Unrepairable requires reason, returns to customer keeping status `Unrepairable` with `released_at` set and `warranty = null`. **FAIL:** Cancelling `phoneJob` after attaching a part left `stock_quantity = 0` and permanently trapped the `RepairTicketPart` on the closed ticket | **FAIL** | `SystemAuditEndToEndTest::test_scenario_e_f_g_h_i_j_k_l_business_rules_and_audit_probes` | `RepairTicketService.php:1182-1243`, `RepairTicketPolicy.php:106-108` |
| **Scenario J: Returning customer** | Tech | Register second visit reusing existing customer record without duplicate; history accessible | Customer reused (`count = 1`), `repairOrders = 2`, previous history preserved. **Gap:** `CustomerController::update()` has no duplicate check; PH `+639` vs `09` fails dedup | **PARTIAL** | `SystemAuditEndToEndTest::test_scenario_e_f_g_h_i_j_k_l_business_rules_and_audit_probes` | `RepairTicketService.php:150-199`, `CustomerController.php:111,168` |
| **Scenario K: Warranty claim** | Tech, Manager, Admin | Eligible claim linked to original repair; expired rejected; rework avoids duplicate billing | Active claim filed (`WC-001`) & expired claim rejected. **FAIL:** Claim creates no linked ₱0.00 rework job; off-by-one expiration on expiry day (`days <= 0`); Manager cannot resolve; dropdown displays blank `()` device name; missing sidebar link for Tech/Manager | **FAIL** | `SystemAuditEndToEndTest::test_scenario_e_f_g_h_i_j_k_l_business_rules_and_audit_probes` + code audit | `WarrantyService.php:41-96`, `Warranty.php:48-70`, `staff/warranty.blade.php:201` |
| **Scenario L: Security & duplicate transactions** | All roles + Anonymous | Prevent unauthorized URLs, duplicate intake/payment/release/stock, cost leaks, unverified portal actions, disabled user access | Duplicate intake (`intake_key`), duplicate part (`operation_key`), duplicate claim, duplicate payment, duplicate release, and basic role URLs (`403`) all blocked. **FAIL:** (1) Anonymous third party approved legacy quotation via `ref` alone; (2) Tech leaked `cost_price` via `/parts/scan`; (3) Deactivated user stayed authorized; (4) Cashier viewed unreleased `RepairOrder`; (5) Tech self-approved own quote; (6) Tech skipped `Testing` QC stage; (7) `/storage/./repair-photos/` path-prefix bypass | **FAIL** | `SystemAuditEndToEndTest` (all 5 tests) + static security audit | `CustomerPortalService.php:53`, `InventoryController.php:553`, `routes/web.php:228`, `RepairOrderController.php:139` |
| **Inquiry E2E Flow** | Public Customer, Tech | Submit inquiry → staff reply → customer views reply → convert to repair order reusing customer | Submit (`201`), staff reply, customer conversation view, and conversion to `RepairOrder` reusing 1 customer record all worked. **Gaps:** No UI Close/Filter control; token never expires; OTP rotates/breaks email links; `device_type` missing on public forms | **PARTIAL** | `SystemAuditEndToEndTest::test_inquiry_e2e_and_additional_critical_audit_probes` | `InquiryController.php`, `InquiryService.php`, `staff/inquiries.blade.php` |
| **Live Browser UI/Mobile/JS Rendering** | All roles | Real viewport layout, Alpine.js modal behavior, camera scanner, print layout | Could not execute in real browser (no Chromium/Playwright binary installed). Verified via static inspection of Blade/JS/CSS | **BLOCKED** | `which chromium google-chrome playwright` returned none | `resources/views/**`, `resources/js/app.js`, `resources/css/app.css` |

---

## 6. Identified Issues Catalog

### CRITICAL Issues

#### CRIT-01: Unauthenticated Access to Private Repair Photos (Path-Prefix Bypass & Webroot Exposure)
- **Affected Module:** Security / Media Storage / Customer Portal
- **Severity:** **Critical**
- **Steps to Reproduce:**
  1. Upload or identify a legacy repair photo in `storage/app/public/repair-photos/<file>.jpg` or `public/repair-photos/<file>.jpg` (50+ real files currently exist on disk).
  2. As an unauthenticated visitor, request `GET /storage/./repair-photos/<file>.jpg` (or `GET /repair-photos/<file>.jpg` under Nginx/Caddy/`php artisan serve`).
- **Expected Behavior:** All repair photos and customer attachments must be stored outside the webroot (`storage/app/private/`) and served exclusively through authorized controller routes (`repairs.photos.view`, `portal.messages.attachment`).
- **Actual Behavior:** `routes/web.php:224` blocks `..`, leading `/`, and leading `\`, but **not `./`**. Line `228` checks `str_starts_with(strtolower($path), 'repair-photos/')`, which `./repair-photos/...` bypasses. `realpath()` at line `232` resolves `./` cleanly and returns the private file with `200 OK` and `Cache-Control: public`. Additionally, `public/repair-photos/` is directly inside webroot, protected only by Apache `.htaccess:9`.
- **Root Cause:** String-prefix check executed on un-normalized `$path` before `realpath()`, missing `DIRECTORY_SEPARATOR` boundary check at `routes/web.php:234`, and unmigrated files left in `public/repair-photos/` and `storage/app/public/repair-photos/`.
- **Related Source Files:** `routes/web.php:223-241`, `public/.htaccess:9`, `app/Providers/AppServiceProvider.php:29-31`, `app/Http/Controllers/RepairTicketController.php:1080-1101`.
- **Recommended Solution:** Move all existing files from `public/repair-photos/` and `storage/app/public/repair-photos/` to `storage/app/private/repair-photos/` (updating `file_path` records). Normalize `$realTarget` first in `/storage/{path}`, enforce `str_starts_with($realTarget, $basePath.DIRECTORY_SEPARATOR)`, and block `repair-photos/` and `portal-attachments/` against the resolved relative path.

#### CRIT-02: Customer Portal Lacks Second-Factor Verification & Rate Limiting (Unauthenticated Quotation Approval & Review Takeover)
- **Affected Module:** Customer Portal / Quotations / Reviews
- **Severity:** **Critical**
- **Steps to Reproduce:**
  1. Send unthrottled requests to `GET /track?ref=RS-2041`, `RS-2042`, ... with `Accept: application/json` (or obtain any `REP-` reference from a printed slip).
  2. Without verifying phone number or OTP (and without even visiting `/track` first), POST to `POST /track/quotations/{id}/decision` with `ref` and `decision=Approved` (or `POST /track/messages`, `PATCH /track/reviews/{id}`).
- **Expected Behavior:** Sensitive portal actions (viewing photos/messages, approving/declining quotations, posting/editing reviews) must require second-factor verification (e.g., last 4 digits of registered mobile or email OTP) and `/track` must be rate-limited.
- **Actual Behavior:** `CustomerPortalService::verifiedTicket()` only looks up `findReference($ref)` with zero verification and zero `hasAccess()` check. Proven in `SystemAuditEndToEndTest`: an unauthenticated fresh session approved a pending quotation using only the ticket number.
- **Root Cause:** Verification (`mobile_last4` or OTP) was removed from `/track`, `verifiedTicket()` became a misnomer, and `routes/web.php:56` has no `throttle` middleware.
- **Related Source Files:** `routes/web.php:56-62`, `app/Services/CustomerPortalService.php:21-67`, `app/Http/Controllers/CustomerPortalController.php:34-192`, `app/Http/Controllers/CustomerReviewController.php:62-153, 226-243`.
- **Recommended Solution:** Add `throttle:30,1` on `GET /track`; require `mobile_last4` (already indexed in `customers.mobile_last4`) or email OTP session verification (`hasAccess()`) before viewing photos/messages or submitting `decideQuotation`, `sendMessage`, and `reviews.store/update`; migrate legacy `RS-xxxx` tickets to high-entropy tracking references or enforce strict OTP for legacy lookups.

#### CRIT-03: Deactivated Staff Accounts Retain Full Authenticated Access
- **Affected Module:** Authentication / RBAC
- **Severity:** **Critical**
- **Steps to Reproduce:**
  1. Log in as a Technician.
  2. Admin sets `is_active = false` on that user via `PUT /users/{user}`.
  3. The deactivated Technician continues accessing `GET /repairs`, `POST /repairs`, etc.
- **Expected Behavior:** Deactivating a user immediately terminates active sessions and blocks all further requests.
- **Actual Behavior:** Proven in `SystemAuditEndToEndTest` (probe #8): deactivated user receives `200 OK` on `/repairs` because `is_active` is only checked during `Auth::attempt()` at login and active sessions are never invalidated.
- **Root Cause:** Missing global `EnsureUserIsActive` middleware on the `auth` group and no session/remember-token revocation in `AdminController::updateUser()`.
- **Related Source Files:** `bootstrap/app.php:14-16`, `app/Http/Controllers/AuthController.php:34`, `app/Http/Controllers/AdminController.php:226-232`.
- **Recommended Solution:** Add an `EnsureUserIsActive` middleware to authenticated routes that logs out inactive users with `403`/redirect, and delete rows from `sessions` + rotate `remember_token` whenever a user is deactivated, password-reset, or role-changed.

#### CRIT-04: Privilege Escalation via `UserPolicy` When `Users and roles` Permission Is Granted
- **Affected Module:** RBAC / User Management
- **Severity:** **Critical**
- **Steps to Reproduce:**
  1. Admin enables `Users and roles` for `Shop Manager` in `/users` permissions matrix (encouraged by `forgot-password.blade.php:31`).
  2. Shop Manager calls `POST /users` with `role=Administrator` or `PUT /users/{self}` with `role=Administrator` or `POST /users/permissions`.
- **Expected Behavior:** Only `Administrator` should be able to create/modify/delete Administrators or alter `role_permissions`.
- **Actual Behavior:** `UserPolicy` checks only `$user->hasModuleAccess('Users and roles')` without verifying `$user->isAdministrator()`, granting full Administrator takeover.
- **Root Cause:** Missing `isAdministrator()` guard in `UserPolicy` and missing `LOCKED_MODULES` protection on `Users and roles`, `Backup and restore`, and `Settings`.
- **Related Source Files:** `app/Policies/UserPolicy.php:9-36`, `app/Http/Controllers/AdminController.php:156-320`, `app/Models/RolePermission.php:30-32`.
- **Recommended Solution:** Restrict `UserPolicy` mutations and `AdminController::togglePermission()` to `$user->isAdministrator()`, and lock `Users and roles`, `Backup and restore`, and `Settings` in `RolePermission::LOCKED_MODULES`.

#### CRIT-05: Confidential Purchase Cost & Markup Leaked to Technicians
- **Affected Module:** Inventory / RBAC
- **Severity:** **Critical**
- **Steps to Reproduce:**
  1. Log in as Technician (`jun@irepair.com`).
  2. Call `POST /parts/scan` with `code=P-001` or inspect rendered HTML of `GET /parts`.
- **Expected Behavior:** Technicians must only see stock availability and customer selling price (`unit_price`), never supplier purchase cost (`cost_price`) or `markup_percent`.
- **Actual Behavior:** Proven in `SystemAuditEndToEndTest` (probe #2): `POST /parts/scan` returns `"cost_price": 987.65` and `"markup_percent": 15` in JSON; `staff/parts.blade.php:25-26` embeds `cost_price` and `markup_percent` for all parts into `workbenchConfig` HTML; `?sort=cost_desc` works for Technicians.
- **Root Cause:** `InventoryController::serializePart()` omitted masking `cost_price`/`markup_percent`, and `staff/parts.blade.php` serialized all fields unconditionally.
- **Related Source Files:** `app/Http/Controllers/InventoryController.php:46-49, 553-554`, `resources/views/staff/parts.blade.php:13-37`.
- **Recommended Solution:** Omit `cost_price`, `markup_percent`, `cost_value`, and `profit_margin` from both `serializePart()` and `workbenchConfig` whenever `$user->isTechnician()`, and block `sort=cost_*` for Technicians.

#### CRIT-06: "Use for Repair" Action on Inventory Page Always Fails with 404
- **Affected Module:** Inventory Integration / Repair Parts Consumption
- **Severity:** **Critical**
- **Steps to Reproduce:**
  1. Open `/parts` as Technician or Admin, scan a part, select "Release to Repair", choose an active repair ticket, and submit.
- **Expected Behavior:** Part is deducted and attached to the selected repair ticket with idempotency protection.
- **Actual Behavior:** Proven in `SystemAuditEndToEndTest` (probe #3): `POST /repairs/{numeric_id}/parts` returns `404 Not Found`.
- **Root Cause:** `staff/parts.blade.php:675` populates `<option value="{{ $rt->id }}">`, and `app.js:189` submits `/repairs/${this.opTicketId}/parts`, whereas `RepairTicket::getRouteKeyName()` (`RepairTicket.php:338-341`) binds on `ticket_number` (`JOB-...`). Additionally, `$activeRepairTickets` includes `Ready for Pickup` and `Unrepairable` tickets, and the form omits `operation_key`.
- **Related Source Files:** `resources/views/staff/parts.blade.php:626-684`, `resources/js/app.js:186-190`, `app/Http/Controllers/InventoryController.php:157-166`, `app/Models/RepairTicket.php:338-341`.
- **Recommended Solution:** Set `<option value="{{ $rt->ticket_number }}">`, include a hidden UUID `operation_key`, and filter `$activeRepairTickets` to approved, assigned, unpaid tickets in `Assigned`/`In Progress`/`On Hold`/`Waiting for parts`/`Testing`.

#### CRIT-07: Cancelled & Unrepairable Tickets Permanently Trap Consumed Inventory
- **Affected Module:** Repair Lifecycle / Inventory Integration
- **Severity:** **Critical**
- **Steps to Reproduce:**
  1. Attach a scarce part (`stock = 1` → `0`) to an `In Progress` ticket.
  2. Manager cancels the ticket (`POST /repairs/{ticket}/cancel`) or Technician marks it `Unrepairable`.
  3. Attempt to remove/return the part via `DELETE /repairs/{ticket}/parts/{id}`.
- **Expected Behavior:** Cancelling or marking a device unrepairable must require explicit part disposition (return unused parts to stock or log as damaged/unrecoverable) before closing; stock must never silently vanish.
- **Actual Behavior:** Proven in `SystemAuditEndToEndTest`: `cancelTicket()` leaves `stock_quantity = 0` and keeps the `RepairTicketPart` attached. Once closed, `RepairTicketPolicy::performRepair()` returns `false` (even for Administrators), permanently locking out `removePart()`.
- **Root Cause:** Neither `cancelTicket()` nor `updateStatus(..., Unrepairable)` checks `$lockedTicket->partsUsed()->exists()`.
- **Related Source Files:** `app/Services/RepairTicketService.php:883-906, 1182-1243`, `app/Policies/RepairTicketPolicy.php:106-108`.
- **Recommended Solution:** Block cancellation / `Unrepairable` while `partsUsed` is non-empty (or add an atomic disposition choice on cancel/unrepairable: `Return all unused parts to stock` vs `Record installed parts as damaged/consumed loss`).

#### CRIT-08: Ready-for-Pickup Customer Email Never Triggers & Staff Reply Emails Send Broken `JOB-` Links
- **Affected Module:** Notifications / Email / Customer Portal
- **Severity:** **Critical**
- **Steps to Reproduce:**
  1. Move a `RepairOrder` device (`JOB-X-1`) to `Ready for Pickup` → inspect generated `RepairStatusUpdatedMail`.
  2. Send a staff reply (`POST /repairs/{ticket}/reply`) → inspect generated `CustomerReplyMail` subject & URL.
- **Expected Behavior:** Ready-for-pickup emails use the pickup-ready subject and counter pickup instructions; reply emails link to `/track?ref=REP-...&device={id}&tab=messages`.
- **Actual Behavior:** Proven in `SystemAuditEndToEndTest` (probes #5 & #6):
  - `RepairStatusUpdatedMail.php:23`, `repair-status.blade.php:13`, and `repair-status-text.blade.php:8` check `$ticket->status === 'Ready for pickup'` (lowercase `p`), which **never matches** `RepairTicket::STATUS_READY_FOR_PICKUP` (`'Ready for Pickup'`).
  - `CustomerReplyMail.php:27` and its templates emit `$ticket->ticket_number` (`JOB-...`), which `CustomerPortalService::findReference():24` explicitly rejects as "not found".
- **Root Cause:** Case-sensitivity drift from legacy status strings, and `CustomerReplyMail` was not updated to use `$ticket->trackingReference()`.
- **Related Source Files:** `app/Mail/RepairStatusUpdatedMail.php:23`, `resources/views/emails/repair-status.blade.php:13`, `resources/views/emails/repair-status-text.blade.php:8`, `app/Mail/CustomerReplyMail.php:27`, `resources/views/emails/customer-reply.blade.php:9-20`.
- **Recommended Solution:** Replace `$ticket->status === 'Ready for pickup'` with `$ticket->isReadyForPickup()`, and update `CustomerReplyMail` + templates to use `$ticket->trackingReference()` plus `'device' => $ticket->repair_order_id ? $ticket->id : null`.

#### CRIT-09: Revenue & Analytics Reports Are Fabricated / Disconnected from Actual Payments
- **Affected Module:** Reports / Dashboards / Financial Integrity
- **Severity:** **Critical**
- **Steps to Reproduce:**
  1. Inspect `/reports?tab=Income` and `/reports?tab=Analytics` against actual `invoices` (`payment_status = 'Paid'`).
- **Expected Behavior:** All revenue and analytics numbers must aggregate real database transactions accurately by date range and year.
- **Actual Behavior:**
  - `getIncomeSeries()` reads pre-seeded `monthly_revenues` (`DatabaseSeeder.php:262-281` inserts ₱506,000 with zero paid invoices), contradicting Dashboard's `SUM(paid invoices)`.
  - `getIncomeSeries('ytd')` does not filter by current year and slices the last 10 rows (`slice(-10)`), dropping months and mixing years.
  - `analyticsReport()` (`ReportAnalyticsService.php:521-526`) literally hardcodes `Q1 = 125`, `Q2 = 142`, `Q3 = 175`, `442`, `64`, `61`, and `'2026 so far'`.
- **Root Cause:** Prototype/demo placeholder data and legacy `monthly_revenues` cache table never replaced with live `invoices` / `repair_tickets` aggregation.
- **Related Source Files:** `app/Services/ReportAnalyticsService.php:47-68, 521-526`, `database/seeders/DatabaseSeeder.php:262-281`.
- **Recommended Solution:** Compute monthly revenue directly from `invoices` where `payment_status = 'Paid'` grouped by `YEAR(paid_at), MONTH(paid_at)`, fix `ytd` to filter current year (all 12 months), and compute quarterly/analytics KPIs from live `repair_tickets` and `invoices`.

#### CRIT-10: Plaintext SMTP Password Exposure & Unencrypted Offsite Backup / Unsafe SQL Restore
- **Affected Module:** Admin Settings / Backup & Restore / Security
- **Severity:** **Critical**
- **Steps to Reproduce:**
  1. Save SMTP credentials in `/settings`; log in as any low-privilege role (e.g., Cashier) — `AppServiceProvider.php:126,157` passes `ShopSetting::allKeyed()` including plaintext `mail_password` to `layouts.staff`.
  2. Trigger `POST /backups/offsite-now` with any `recipient_email` — emails an unencrypted full DB dump (hashes, sessions, PII, `mail_password`).
  3. Trigger `POST /backups/{backup}/restore` on a missing file (like seeded `initial_seed.sqlite`) — logs `"Database restored"` while doing nothing; on `.sql` files, runs unverified `DB::unprepared()`.
- **Expected Behavior:** Secrets must be encrypted at rest (`Crypt::encryptString`), never passed to non-Admin views or emailed unencrypted; backups must use safe online snapshots (`VACUUM INTO` / `mysqldump` with error checking) and strict restore validation.
- **Actual Behavior:** Plaintext `mail_password`, unencrypted emailed DB dumps, silent exception swallowing in `generateSqlDump():362-364`, SQLite hot-copying `database.sqlite` even during `:memory:` tests (leaving 100+ files in `storage/app/backups/`), and silent no-op restores.
- **Root Cause:** Missing encryption on sensitive settings and brittle custom backup/restore implementation.
- **Related Source Files:** `app/Models/ShopSetting.php:59`, `app/Providers/AppServiceProvider.php:126,157`, `app/Services/BackupService.php:31-115, 199-210, 306-370`, `app/Http/Controllers/AdminController.php:476-501`.
- **Recommended Solution:** Encrypt `mail_password` via Laravel `Crypt`, strip sensitive keys before sharing `$shopSettings` to views, remove/disable unencrypted email backups (or encrypt archives), fix `BackupService` to respect active DB path, fail loudly on dump/restore errors, validate `basename()`, and audit `downloadBackup()`.

---

### HIGH Issues

#### HIGH-01: Quality Checking (`Testing`) Stage Can Be Completely Skipped
- **Affected Module:** Repair Workflow / Quality Checking
- **Severity:** **High**
- **Steps to Reproduce:** Move an assigned ticket to `In Progress`, then immediately `PATCH /repairs/{ticket}/status` with `status=Ready for Pickup`, `quality_checked=1`, `work_performed=...` (without ever entering `Testing`).
- **Expected Behavior:** Devices must transition `In Progress` → `Testing` (`Quality Checking`) → `Ready for Pickup` with recorded functional test results and explicit failed-QC handling.
- **Actual Behavior:** Proven in `SystemAuditEndToEndTest`: `In Progress`, `On Hold`, and `Waiting for parts` all allow jumping directly to `Ready for Pickup`; legacy non-`JOB-` tickets don't even require `quality_checked`.
- **Root Cause:** `RepairTicket::STATUS_TRANSITIONS` lines `153`, `154`, `162` include `STATUS_READY_FOR_PICKUP` directly; `RepairTicketService::updateStatus():936` only checks a boolean flag on `JOB-` tickets.
- **Related Source Files:** `app/Models/RepairTicket.php:153-163`, `app/Services/RepairTicketService.php:935-948, 1047-1180`.
- **Recommended Solution:** Remove `STATUS_READY_FOR_PICKUP` from `STATUS_IN_PROGRESS`, `STATUS_ON_HOLD`, and `STATUS_AWAITING_PARTS` transitions (requiring `STATUS_QUALITY_CHECK` first); enforce structured QC test results + `quality_checked_by_user_id` on all tickets; enforce `STATUS_TRANSITIONS` in `updateDeviceStatus()` too.

#### HIGH-02: Quotation-to-Invoice Disconnect Ignores Actual Consumed Parts
- **Affected Module:** Inventory / Quotations / Billing
- **Severity:** **High**
- **Steps to Reproduce:** Approve a quotation with `parts_cost = ₱1,000` (or `₱0` labor-only), then attach a `₱3,600` OLED part via `POST /repairs/{ticket}/parts`. View the generated `Invoice`.
- **Expected Behavior:** Invoice itemizes actual parts used (or enforces reconciliation/revision whenever actual parts consumed differ from quoted parts).
- **Actual Behavior:** `InvoicePaymentService::syncInvoiceForTicket():62-108` completely ignores `$ticket->partsUsed` whenever `$approvedQuotation !== null`, writing only a lump-sum `quoted_parts` row (`₱1,000` or `₱0`).
- **Root Cause:** Quotation branch in `syncInvoiceForTicket()` returns early at line `107` without checking or itemizing `partsUsed`.
- **Related Source Files:** `app/Services/InvoicePaymentService.php:60-108`, `app/Services/RepairTicketService.php:1353, 1387`.
- **Recommended Solution:** Display itemized attached `RepairTicketPart` rows under the approved parts allocation on the invoice (keeping customer total locked to the approved quotation) and trigger a hard warning/block requiring a revised quotation if consumed parts retail total exceeds approved `parts_cost` (or if a part is attached to a labor-only quote).

#### HIGH-03: Warranty Claims Are Flat Text Logs with No Linked Rework Ticket & Off-by-One Expiration
- **Affected Module:** Warranty & After-Sales
- **Severity:** **High**
- **Steps to Reproduce:**
  1. Release a fixed device → warranty created (`expires_at = today + 90d`).
  2. File a warranty claim → only creates a `warranty_claims` row; no rework ticket exists to assign a tech or deduct a replacement part at ₱0.00.
  3. On `expires_at` (day 0 remaining), attempt to file a claim → rejected as `'Expired'`.
  4. Open `/warranty` as Technician → sidebar has no Warranty link; dropdown shows blank `()`.
- **Expected Behavior:** Warranty remains valid through end of `expires_at` (`$days < 0`); claims can launch a linked ₱0.00 warranty rework job preventing duplicate customer billing; Technicians and Managers can access `/warranty` from the sidebar.
- **Actual Behavior:** Off-by-one expiration (`Warranty.php:48-70`), flat log-only claims, non-atomic `WC-###` numbering (`WarrantyService.php:51-52`), broken `$device->brand`/`$device->model` in `warranty.blade.php:201`, missing sidebar links (`layouts/staff.blade.php:73-131, 172-235`), and zero visibility on customer portal.
- **Root Cause:** Warranty module implemented as a standalone registry rather than connected to `RepairTicket` rework flow.
- **Related Source Files:** `app/Services/WarrantyService.php:18-96`, `app/Models/Warranty.php:48-70`, `app/Http/Controllers/WarrantyController.php:27-93`, `resources/views/staff/warranty.blade.php:115, 201`.
- **Recommended Solution:** Fix `$days < 0` expiration logic, wrap `WC-###` generation in locked sequence, fix `device->brand_model` + eager loading, add sidebar links, show warranty status on `/track`, and add a "Create ₱0.00 Warranty Rework Job" flow (pending client policy confirmation).

#### HIGH-04: Multi-Device Order Summary Omits "Approved Unpaid Charges" & Order Payments Skip `AuditLog`
- **Affected Module:** Multi-Device Repair Orders / Financial Reporting / Audit Trail
- **Severity:** **High**
- **Steps to Reproduce:** Run the 3-device benchmark scenario (iPhone ₱2,500 Released/Paid, Tablet ₱1,500 In Progress/Approved/Unpaid, Laptop ₱500 Pending Approval). Inspect `RepairOrderService::summary()` and `audit_logs`.
- **Expected Behavior:** Order financial summary clearly shows Combined Estimates (`₱4,500`), Paid (`₱2,500`), Approved Unpaid (`₱1,500`), and Pending Approval (`₱500`); payment is logged in global `audit_logs`.
- **Actual Behavior:** Proven in `SystemAuditEndToEndTest`: `summary()['balance']` is `₱0.00` (because `charges` ignores approved In-Progress devices until `Ready for Pickup`), `portal/track.blade.php` shows no order-level financial breakdown, and `HandlePaymentRecorded.php:22-33` returns early without calling `AuditService::log()`.
- **Root Cause:** `RepairOrderService::summary()` conflated "payable at counter now" with "approved unpaid balance", and `HandlePaymentRecorded` omitted the audit call in the `$event->payment !== null` branch.
- **Related Source Files:** `app/Services/RepairOrderService.php:25-47`, `app/Listeners/HandlePaymentRecorded.php:22-33`, `resources/views/repairs/order.blade.php:96-105`, `resources/views/portal/track.blade.php:425-478`.
- **Recommended Solution:** Expose distinct `payable_now`, `approved_unpaid` (`approved - paid`), and `combined_estimates` (`approved + pending`) metrics in `RepairOrderService::summary()` and render them cleanly on both staff order view and customer portal; log order payments in `HandlePaymentRecorded`.

#### HIGH-05: Cashier Bypasses Ticket & Invoice Restrictions via `RepairOrderController`
- **Affected Module:** RBAC / Cashier Workflow
- **Severity:** **High**
- **Steps to Reproduce:** Log in as Cashier (`cashier@irepair.com`) and visit `GET /repair-orders/{reference_number}` for a newly received/diagnosing order with no ready/paid invoice.
- **Expected Behavior:** Cashiers should only see orders with ready-for-pickup, paid, or return-eligible devices (consistent with `InvoicePolicy::view()`).
- **Actual Behavior:** Proven in `SystemAuditEndToEndTest` (probe #4): returns `200 OK`, exposing all jobs, diagnoses, and quotations on `/repair-orders/{order}`, `/receipt`, and `/quotation`.
- **Root Cause:** `RepairOrderController::authorizeView()` line `139` grants unconditional access whenever `$user->isCashier() && Gate::allows('viewAny', Invoice::class)`.
- **Related Source Files:** `app/Http/Controllers/RepairOrderController.php:21-76, 135-142`, `app/Policies/InvoicePolicy.php:21-25`.
- **Recommended Solution:** Restrict Cashier view access on `RepairOrderController` to orders having at least one job that is payment-eligible, release-eligible, return-eligible, or paid, and filter visible financial/quote details accordingly.

#### HIGH-06: Events Fired Inside `DB::transaction()` Across 5 Repair Service Methods
- **Affected Module:** Data Integrity / Notifications
- **Severity:** **High**
- **Steps to Reproduce:** Inspect `RepairTicketService` lines `710`, `845`, `1036`, `1170`, `1234`.
- **Expected Behavior:** Side effects (emails, `SystemNotification` alerts) must execute via `DB::afterCommit()` so rolled-back transactions never send phantom emails.
- **Actual Behavior:** `recordQuotationDecision()`, `assignTechnician()`, `updateStatus()`, `updateDeviceStatus()`, and `cancelTicket()` dispatch `event(new RepairStatusUpdated(...))` synchronously inside `DB::transaction()`.
- **Root Cause:** Inconsistent adoption of `DB::afterCommit()` (used in `createQuotation()` and `InvoicePaymentService`, missed in the other 5 methods).
- **Related Source Files:** `app/Services/RepairTicketService.php:710-715, 845-850, 1036-1041, 1170-1175, 1234-1239`.
- **Recommended Solution:** Wrap all 5 `event(new RepairStatusUpdated(...))` calls in `DB::afterCommit(...)`.

#### HIGH-07: Stock Count Double-Finalization Race & Non-Atomic Supplier Purchases
- **Affected Module:** Inventory / Concurrency / Suppliers
- **Severity:** **High**
- **Steps to Reproduce:**
  1. Double-click "Finalize & post variances" on `/parts` stock count (no submit-lock and `isInProgress()` checked outside transaction without `lockForUpdate()`).
  2. Record a supplier purchase in `/suppliers` for a part with explicit `0%` markup, or trigger an error mid-request.
- **Expected Behavior:** Finalizing a stock count locks the `StockCount` row inside `DB::transaction()` so it executes exactly once; supplier purchase runs atomically in a single transaction and preserves `0%` markup.
- **Actual Behavior:** `StockCountService::finalizeCount():103` checks status outside transaction; `SupplierController::storePurchase():109-187` runs 4 separate writes outside `DB::transaction()` and overwrites `0%` markup with `10%` default (`> 0` check).
- **Root Cause:** Missing row-level locking on `StockCount`, missing `DB::transaction()` in `SupplierController::storePurchase()`, and truthy `> 0` markup check.
- **Related Source Files:** `app/Services/StockCountService.php:27-62, 101-158`, `app/Http/Controllers/SupplierController.php:109-187`, `resources/views/staff/suppliers.blade.php:13-15`.
- **Recommended Solution:** Lock `StockCount` inside `DB::transaction()` in `finalizeCount()`, block concurrent in-progress counts, wrap `SupplierController::storePurchase()` in `DB::transaction()` with `lockForUpdate()` on `Part`, and use `Part::effectiveMarkupPercent()` so `0%` markup is honored.

#### HIGH-08: Customer Reviews Auto-Publish With Zero Moderation Controls & Self-Unhide Bypass
- **Affected Module:** After-Sales / Customer Reviews
- **Severity:** **High**
- **Steps to Reproduce:**
  1. Submit a review on a released ticket with profanity/PII and `publication_consent=true` (pre-checked by default).
  2. Log in as Admin/Manager at `/reviews` and try to hide it.
  3. Even if hidden in DB, customer calls `PATCH /track/reviews/{id}`.
- **Expected Behavior:** Staff must be able to hide/moderate reviews; customer edits must not automatically unhide a moderated review; publication consent should be opt-in.
- **Actual Behavior:** Reviews publish immediately to `/` and `/customer-reviews`; zero moderation routes exist; `CustomerReviewService::updateReview():201-205` unconditionally resets `status` to `Published` and clears `moderation_reason`.
- **Root Cause:** Moderation schema (`STATUS_HIDDEN`, `moderation_reason`, `moderated_by`) was migrated without controller routes/UI, and `updateReview()` overwrites moderation state.
- **Related Source Files:** `app/Services/CustomerReviewService.php:90, 201-205`, `app/Http/Controllers/CustomerReviewController.php`, `routes/web.php:199`, `resources/views/portal/track.blade.php:37`.
- **Recommended Solution:** Add `PATCH /reviews/{review}/moderate` (Admin/Manager) to hide/publish with reason, preserve `STATUS_HIDDEN` (or move to `Pending`) on customer edits, and default `publication_consent` to opt-in (`false`).

#### HIGH-09: Broken Customer Deduplication, Silent Overwrites, `quickStore` Fake Phones & O(N) Table Scans
- **Affected Module:** Customer Registration / Inquiries / Intake
- **Severity:** **High**
- **Steps to Reproduce:**
  1. Register a customer with `09171234567`, then submit an inquiry with `+63 917 123 4567` and a different email → duplicate customer created.
  2. Edit a customer in `/customers` to match another customer's email/mobile → succeeds with duplicate.
  3. Register a "new" customer at `/repairs/create` using an existing phone number → silently overwrites existing customer's email/address/addresses while keeping old name.
  4. POST `/repairs/quick` → creates customer with hardcoded fake mobile `09170001234` and `intake_receipt = null`.
- **Expected Behavior:** Normalized phone + email deduplication at DB level without full-table scans, explicit staff confirmation on collision, and no fake phone numbers.
- **Actual Behavior:** Proven in `SystemAuditEndToEndTest` (probe #7) & code inspection (`Customer::query()->get()->first(...)` in 4 services/controllers).
- **Root Cause:** No `mobile_normalized` indexed column or unique constraints on `customers`, unguarded `quickCreate()`, and destructive `syncAddresses()` on update.
- **Related Source Files:** `app/Services/RepairTicketService.php:164-203, 383-435`, `app/Http/Controllers/CustomerController.php:111-114, 168-244`, `app/Services/InquiryService.php:65-75`.
- **Recommended Solution:** Add indexed `mobile_normalized` (canonical `639XXXXXXXXX`) + `email` index on `customers`, replace `Customer::query()->get()` scans with indexed SQL lookups, validate duplicates on `CustomerController::update()`, warn staff instead of silently overwriting on intake match, and remove `POST /repairs/quick`.

#### HIGH-10: Technician Workload, Dashboard, & Multi-Device KPI Miscalculations
- **Affected Module:** Dashboards / Reports / Team Management
- **Severity:** **High**
- **Steps to Reproduce:**
  1. Open `/technicians` when technicians have `Ready for Pickup`, `Estimate Declined`, `Cancelled`, or `Unrepairable` tickets.
  2. Search on Cashier `/dashboard?q=...`.
  3. Open `/reports?tab=Customers` after 1 customer drops off 3 devices in 1 visit.
- **Expected Behavior:** Accurate open/ready/closed workload counts; search filters table without corrupting global KPI cards; "Repeat customer" counts visits (`repairOrders > 1`), not devices.
- **Actual Behavior:**
  - `staff/technicians.blade.php:77,160,179` checks `'Ready for pickup'` (lowercase `p`) → Ready count is always `0`.
  - `TeamReportController.php:46` & `technicians.blade.php:76,159,178` omit `Estimate Declined`, `Cancelled`, and `Unrepairable` from closed statuses → inflated active workloads.
  - `DashboardController.php:284-300` filters `$paymentQueue` by `$search` *before* summing `$outstandingPaymentsTotal`.
  - `ReportAnalyticsService::customersReport():480-482` counts `repairTickets` > 1 instead of `repairOrders` > 1, flagging single-visit multi-device customers as "Repeat customers".
  - `DashboardController.php:115-123` omits `Unrepairable` from all status tiles; `AppServiceProvider.php:46-52, 99-103` diverges from `RepairTicket::isClosed()` and `isEligibleForPayment()`.
- **Root Cause:** Duplicated, inconsistent hardcoded status arrays scattered across controllers, views, and providers instead of centralized model scopes (`scopeOpen()`, `scopeClosed()`, `scopePaymentEligible()`).
- **Related Source Files:** `app/Http/Controllers/TeamReportController.php:46`, `resources/views/staff/technicians.blade.php:76-78,159-180`, `app/Http/Controllers/DashboardController.php:115-123, 284-300`, `app/Services/ReportAnalyticsService.php:93-136, 478-499`, `app/Providers/AppServiceProvider.php:46-52, 99-103`.
- **Recommended Solution:** Centralize status scopes on `RepairTicket` (`scopeActive`, `scopeClosed`, `scopeEligibleForPayment`), fix lowercase `'Ready for pickup'` checks, compute Cashier KPIs before applying search filters, and count `repairOrders` for repeat-customer metrics.

#### HIGH-11: Technician Can Self-Approve Own Quotation & Inquiry Reference/Token Vulnerabilities
- **Affected Module:** Quotations / Customer Inquiries
- **Severity:** **High**
- **Steps to Reproduce:**
  1. Technician submits Quotation v1 and immediately calls `POST /repairs/{ticket}/quotations/{q}/decision` (`decision=Approved`) → succeeds (`SystemAuditEndToEndTest`).
  2. Submit concurrent inquiries → `InquiryService::generateReferenceNumber()` can collide on `UNIQUE` `reference_number`.
  3. Use `/inquiry/c/{token}` weeks later → never expires; verify OTP → rotates token, breaking previously emailed links; wrong OTP guesses have no per-inquiry lockout.
- **Expected Behavior:** Staff-assisted approvals record channel/evidence (and optionally enforce separation of duties); inquiry numbers are concurrency-safe; tokens have TTL; OTP has attempt lockout (e.g., 5 attempts) without silently breaking valid links.
- **Actual Behavior:** Proven in `SystemAuditEndToEndTest` & code audit (`RepairTicketPolicy.php:93-95`, `InquiryService.php:26-42, 59-60, 216-246`).
- **Root Cause:** Overly permissive `recordCustomerDecision` for diagnosing technicians with hardcoded `'Staff Assisted'` string, unlocked `INQ-` sequence generation, and missing token TTL / OTP attempt tracking.
- **Related Source Files:** `app/Policies/RepairTicketPolicy.php:83-98`, `app/Http/Controllers/RepairTicketController.php:805`, `app/Services/InquiryService.php:26-42, 59-60, 216-246`.
- **Recommended Solution:** Add approval channel selector (`Counter Walk-in`, `Phone Call`, `SMS/Messenger`) + optional customer confirmation note/policy check; lock/retry `INQ-` generation; add `otp_attempts` lockout (max 5) and `access_token_expires_at`.

---

### MEDIUM Issues

| ID | Issue Title | Affected Module | Root Cause & Source Files | Recommended Solution |
|---|---|---|---|---|
| **MED-01** | **Silent MySQL → SQLite Fallback & SQLite `lockForUpdate` Ineffectiveness** | Database / Concurrency | `config/database.php:20-45, 67-71` falls back to SQLite silently in `local` env; SQLite ignores `lockForUpdate()`, risking race conditions | Remove silent fallback (fail fast if MySQL is down); if SQLite is used, enable WAL + `busy_timeout` + `IMMEDIATE` transactions |
| **MED-02** | **Destructive `cascadeOnDelete()` on `repair_assignments` & User Hard-Deletes** | Database Integrity | `2026_11_25_000001:35-36` cascades deleting `users` to `repair_assignments`; `AdminController::destroyUser():270-271` leaves active tickets unassigned | Use `SoftDeletes` on `User` and `Customer`; change `repair_assignments` FKs to `restrictOnDelete()` or `nullOnDelete()`; block deleting users with active assigned repairs |
| **MED-03** | **Validation Error Toasts Silently Dropped When Any `<dialog open>` Is Active** | UI/UX / Forms | `resources/js/app.js:1449-1452` exits `pushToast()` if `dialog[open]` exists, while re-opened modals on `repairs/show.blade.php:80-83` lack inline `@error` blocks | Render inline `$errors` inside every modal and remove the early-return suppression in `toastManager` |
| **MED-04** | **Split Cashier UX & Feature Parity Gap on `/repair-orders/{order}`** | Cashier / Billing UI | `staff/invoices.blade.php:115,150` routes col 1 to `invoices.show` and col 7 to `repair-orders.show`; `order.blade.php:145-208` lacks change calculator, itemization, print/email receipt, pre-filled recipient, auto-checked single device, and submit-locking | Upgrade `repairs/order.blade.php` to full Cashier checkout parity and point all Cashier links there consistently |
| **MED-05** | **Dead Manager Sidebar Code & Broken Navigation Links** | Navigation / UI | `layouts/staff.blade.php:172-234` vs `339,347,372` hides 6 permitted Manager modules; `repair-orders.*` never highlights; `notifications.blade.php:90` uses `?tab=low` instead of `?status=low`; `repairs.blade.php:168` links to nonexistent `#manager-assignment-heading` | Fix Manager sidebar, highlight `repair-orders.*`, fix query param & anchor, add Admin link to `assignments.index` |
| **MED-06** | **Global Shared `system_notifications.is_read` & Missing Inquiry Notifications** | Notifications | Single boolean `is_read` (`SystemNotification.php:10`, `AdminController.php:107`) lets one user clear notifications for everyone; `scopeVisibleTo()` omits `Inquiry Reply` for Techs and all inquiry alerts for Cashiers | Add per-user `notification_reads` pivot (or `user_id` targeting) and fix `scopeVisibleTo()` for Cashiers/Techs/Managers |
| **MED-07** | **`notification_channel = 'None'` Ignored & Listeners Skip `configureMailer()`** | Email / Settings | `HandlePaymentRecorded.php:44`, `EmailService.php:223-265` ignore `notification_channel`; listeners never call `configureMailer()` | Centralize mail sending through `EmailService::configureMailer()` and honor `notification_channel` consistently (except OTP/test emails) |
| **MED-08** | **Inventory Report Distortions (`limit(150)` Before KPI Sum, Unnetted Returns, Omitted Adjustments)** | Reports / Inventory | `ReportAnalyticsService.php:235-303, 414-436` truncates at 150 rows before summing KPIs, ignores `returned` in best-selling parts, omits `adjustment`/`stock_count` from movement KPIs, and counts unpaid/cancelled parts as "Billed" | Aggregate KPIs in SQL before paginating/limiting; net `returned` against `used`; include all movement types; distinguish consumed vs. billed parts |
| **MED-09** | **Audit Log Blind Spots (Failed Logins Hardcoded `0`, Missing Download/Export Logs, Unshown Categories)** | Audit / Security | `AdminController.php:370` hardcodes `'Failed attempts' => 0`; `downloadBackup()`, `exportCsv()`, `saveStockCount()` not logged; `'customer'` & `'repair'` categories ignored in `audit_logs` UI; unbounded `->get()` | Add Laravel `Failed`/`Logout` listeners, log backup downloads & CSV exports, paginate audit tables, and display `ip_address` + user update diffs |
| **MED-10** | **Missing Unique Constraints, Missing SQLite FK Indexes & `SoftDeletes` Unique Collision** | Database Schema | `parts.code`/`barcode` `UNIQUE` blocks reusing archived part codes; `inquiry_read_states` `UNIQUE(..., user_id)` bypassed by `NULL`; `supplier_purchases.purchase_date` stored as mixed-format `string`; missing FK indexes across 15+ tables | Add composite/partial uniqueness or release deleted codes, normalize `purchase_date` to `DATE`, add explicit FK/search indexes |
| **MED-11** | **Inquiries UI Cannot Close/Filter Inquiries & Replies Reopen `CLOSED` Inquiries** | Customer Inquiries | `staff/inquiries.blade.php:9-16` never renders `$statusLabels` or status update controls; `InquiryService.php:268,320` ignores `ALLOWED_TRANSITIONS`; public forms omit `device_type` (defaults everything to `Phone`) | Add status filter & Close/Reopen controls in `staff/inquiries.blade.php`, enforce `canTransitionTo()` on replies, add `device_type` selector to public forms |
| **MED-12** | **Hardcoded Role Checks Contradict Editable `role_permissions` Matrix** | RBAC | Hardcoded `isCashier()`, `isTechnician()`, `isManager()` checks in Policies/Controllers override `role_permissions` toggles without UI indication | Align `RolePermission::LOCKED_*` with policy invariants so the UI accurately reflects immutable vs. configurable permissions |
| **MED-13** | **Unrestricted Recipient Email on `resend-email` / `email-receipt` & CSV Formula Injection** | Security / Exports | `RepairTicketController.php:1139`, `InvoiceController.php:219` allow sending customer PII/invoices to arbitrary email addresses without throttling; `ReportAnalyticsService::toCsv():74-83` lacks `=,+,-,@` prefix neutralization | Restrict resends to customer's stored email (or require Admin + audit log + throttle); prefix spreadsheet formula characters in `toCsv()` |
| **MED-14** | **Mandatory Email & Un-defaulted 4-Level PSGC Address Hurt Walk-In Intake** | Intake / UX | `RepairTicketController::store():352` requires `email` and `intake.blade.php:171` requires full PSGC lookup with no shop-city default; switching New/Existing wipes typed inputs | Make walk-in email optional, default PSGC Region/City from `ShopSetting`, and make the intake summary/submit `<aside>` sticky on desktop |
| **MED-15** | **Single Photo Slot Per Stage Silently Overwrites & Orphans Old Files** | Diagnosis / Media | `RepairTicketService::uploadPhoto():1464` uses `updateOrCreate(['repair_ticket_id', 'stage'])` without deleting previous file on disk; only 4 stages exist | Allow multiple intake/diagnostic photos per ticket (or delete replaced file on disk cleanly) |
| **MED-16** | **Multiple Mutation Forms Lack Duplicate-Submit Protection** | UI/UX / Transactions | Payment, release, stock count finalize, part attach/remove, backup restore, and customer quote approval forms lack Alpine `submitting` disable guards | Add a global lightweight form submit-lock handler (`data-lock-submit`) across all POST/PATCH/DELETE forms |

---

### LOW Issues

| ID | Issue Title | Affected Module | Source Files | Recommended Solution |
|---|---|---|---|---|
| **LOW-01** | **Double Tab-Skipping on Keyboard Arrow Keys** | UI/UX / Accessibility | `resources/js/app.js:1843-1874`, `repairs/show.blade.php:344-347`, `portal/track.blade.php:728-729` | Remove duplicate `@keydown.arrow-*` handlers where `initAccessibleTablists()` already handles arrow navigation |
| **LOW-02** | **Dynamic Tailwind `grid-cols-{{ ... }}` Breaks Monthly Revenue Chart** | UI/UX / Reports | `resources/views/staff/reports.blade.php:71` | Use inline CSS `style="grid-template-columns: repeat(..., minmax(0, 1fr))"` or safelisted static classes |
| **LOW-03** | **Skeleton Loader Freezes Page for 12s on Backup Download** | UI/UX / Admin | `resources/views/staff/backup.blade.php:295`, `resources/js/app.js:1685` | Add `download` and `data-no-skeleton` attributes to `backups.download` link |
| **LOW-04** | **Orphaned Dead Code (`staff/gallery.blade.php`, `portal/inquiry-track.blade.php`, `CustomerPortalController::submitInquiry()`)** | Maintainability | `resources/views/staff/gallery.blade.php`, `resources/views/portal/inquiry-track.blade.php`, `app/Http/Controllers/CustomerPortalController.php:194-294`, `app/Http/Controllers/AdminController.php:804-926` | Remove dead views/methods cleanly to eliminate confusion and accidental re-exposure |
| **LOW-05** | **Hardcoded Shop Contact Info, `"Gmail"` Copy & Mismatched Dark-Mode Keys in Portal** | Customer Portal UI | `resources/views/portal/track.blade.php:10, 184, 238, 1240-1264`, `welcome.blade.php:4130` | Pull shop contact/hours/maps from `ShopSetting`, replace `"Gmail"` with `"email"`, update placeholder example to `REP-2026-...`, unify `localStorage` theme key |
| **LOW-06** | **Broken `part_code` Display on Suppliers Page & Missing `withTrashed()` on `SupplierPurchase::part()`** | Suppliers | `resources/views/staff/suppliers.blade.php:196`, `app/Models/SupplierPurchase.php:35-38` | Use `$rs->part?->code` and add `->withTrashed()` to `SupplierPurchase::part()` |
| **LOW-07** | **Missing Security Headers on Inquiry Attachments & Legacy Review Photo 404** | Inquiries / Reviews | `InquiryController.php:290, 673`, `CustomerReviewController.php:247-276` | Add `Cache-Control: private, no-store` & `X-Content-Type-Options: nosniff`; support `portal-attachments/` on `local` disk in `viewImage()` |
| **LOW-08** | **Hardcoded Default `'password'` Advertised in UI & Weak `min:6` Rule** | Security / Admin UI | `resources/views/staff/users.blade.php:302`, `AdminController.php:164, 177, 185`, `TeamReportController.php:117` | Require explicit password (min 8+ chars) or generate one-time temporary password on user creation; fix flash message at `AdminController.php:185` |
| **LOW-09** | **Modal Validation Collision (`$errors->has('note')` Opens Unrepairable Modal on Bench Note Failure)** | Repair Workspace UI | `resources/views/repairs/show.blade.php:54, 83, 1152` | Use named error bags (`validateWithBag('statusNote', ...)`) per modal |
| **LOW-10** | **Seeded Parts Missing `cost_price` / `unit_cost` & Historical Receipts Read Live `warranty_days`** | Data Consistency | `database/seeders/DatabaseSeeder.php:246-260`, `DemoDataSeeder.php:378-385`, `InvoiceController.php:131`, `PaymentReceiptMail.php:40` | Populate `cost_price`/`unit_cost` in seeders; read stored `Warranty` duration on receipts instead of live global `ShopSetting` |

---

## 7. Detailed UI/UX Findings

1. **Duplicate Controls & Visual Noise (`resources/views/repairs/show.blade.php`):**
   - `Edit due date` appears both in the overflow `...` menu (`line 184`) and in the Repair Summary card (`line 220`), and uses a free-text `due_label` input (`line 1353`) instead of `<input type="date">`.
   - `Claim job` (`lines 1187, 1218`) and `Assign technician` (`lines 1181, 1212`) render twice stacked directly on top of each other.
   - `Documents` links (`lines 145-169`) duplicate footer quick links (`lines 1260-1281`).
   - Part `Remove` button (`lines 865-871`) is shown without `$repairAuthorized` / `! $isPaid` guards and deletes immediately with zero confirmation.
   - Header (`lines 119-120`) pairs `$ticket->chipClass()` (single device color) with `$overallStatus` (multi-device order text).
   - Print documents (`order-receipt`, `order-quotation`, `quotation-document`) open in the same tab with **no Back button** and **no QR code** on `order-receipt.blade.php`.
2. **Redundant & Overlapping Staff Pages:**
   - `/devices` (`staff/devices.blade.php`) is read-only, unpaginated, has no edit/detail actions, and duplicates `/repairs` + `/customers`.
   - Technician assignment is fragmented across 4 screens (`/dashboard`, `/assignments`, `/repairs` auto-submitting inline select with zero confirmation, and `/repairs/{ticket}` modal).
   - Manager sidebar (`layouts/staff.blade.php:185-212`) has 5 links to `repairs.index` (`Completed Repairs` actually filters `Ready for Pickup`!), while hiding `Audit`, `Invoices`, `Parts`, `Customers`, and `Warranty`.
   - Inventory table rows (`staff/parts.blade.php:495-508`) only expose `Edit` and `Delete`—quick stock actions (`Receive`, `Adjust`, `Damaged`, `History`) are hidden behind the scanner workbench, and `detailModal` (`lines 772-801`) has no trigger button.
   - `staff/parts.blade.php:999-1017` injects an inline SVG barcode for every part in the catalog on every page load even when the print modal is closed.
3. **Customer Portal Usability for Nontechnical Customers (`resources/views/portal/track.blade.php`):**
   - On mobile, pending `Approve Estimate` / `Decline Estimate` CTAs sit ~800–1,000px below the fold (`lines 830-835`). Moving an "Action Needed: Review & Approve Quote" banner to the top of the card will dramatically reduce customer confusion.
   - Multi-device switcher (`lines 443-476`) has broken border/padding styling on unselected cards (`line 452`), no "Quote waiting" badge on sibling devices, two `<h1>` tags (`lines 428, 579`), and no combined order financial summary.
   - Inline alerts duplicate floating toasts (`lines 191-199, 967-977` vs `partials/toast.blade.php:37-65`).
   - Dark-mode contrast breaks on panels with hardcoded light hex values (`intake.blade.php:74`, `philippine-address-picker.blade.php:28,102,379`, `assignments.blade.php:73`, `reports.blade.php:71,146`).

---

## 8. Database & Security Findings Summary

1. **Schema & Integrity Risks:**
   - **Dual multi-device data models** (`RepairOrder` → `RepairTicket` AND legacy `RepairTicket` → `RepairTicketDevice`) coexist, creating duplicate maintenance paths and inconsistent guard checks (`updateDeviceStatus()` skips `STATUS_TRANSITIONS` and `quality_checked`).
   - **Hard deletes everywhere except `Part`:** Deleting a `User` cascades deletion of `repair_assignments` (`2026_11_25_000001:35-36`); deleting a legacy `Customer` cascades deletion of `invoices` and `warranties`.
   - **Missing unique constraints & indexes:** `customers.{email, mobile}`, `suppliers.name`, `repair_ticket_parts.(repair_ticket_id, part_id)`, `repair_ticket_photos.(repair_ticket_id, stage)`, `database_backups.filename`, `inquiry_read_states` NULL-bypass, and missing FK indexes for SQLite across 15+ tables.
   - **Soft-delete + `UNIQUE` conflict on `parts.{code, barcode}`:** Archiving a part permanently blocks reusing its SKU/barcode, and `deletePart()` does not check `stock_quantity > 0`.
   - **Unbounded `->get()` queries** in `CustomerController::index()`, `InquiryController::index()`, `AdminController::audit()`, and `InvoiceController::index()` will degrade memory/latency as shop records grow.
2. **Security Posture Gaps:**
   - Direct private file exposure (`CRIT-01`), unverified public portal state mutations (`CRIT-02`), active sessions for disabled users (`CRIT-03`), `UserPolicy` privilege escalation (`CRIT-04`), Technician cost leak (`CRIT-05`), plaintext `mail_password` & unencrypted emailed backups (`CRIT-10`), Cashier accessing unreleased orders (`HIGH-05`), CSV formula injection (`MED-13`), unthrottled lookup/email endpoints (`GET /track`, `POST /scan`, `resend-email`, `email-receipt`, `test-email`), `APP_DEBUG=true` & `SESSION_ENCRYPT=false` in `.env`, and `0` failed-login audit visibility (`MED-09`).

---

## 9. Feature Inventory Matrix & Client Assumptions

### Feature Classification

| Classification | Features / Modules |
|---|---|
| **Working Correctly** | Multi-device `RepairOrder` parent-child structure & atomic intake rollback (`intake_key`); PSGC cascading Philippine address picker; per-device partial approval & partial pickup; `lockForUpdate` + `operation_key` stock deduction & last-stock contention protection; labor-only repairs; versioned quotation revisions with reason enforcement; GD EXIF-stripping review photo pipeline; basic role-level URL isolation (`403`) |
| **Functionally Incomplete** | Quality Checking (missing mandatory `Testing` transition, checklist & failed-QC log); Warranty Claims (flat text log, no linked rework ticket); Customer Reviews (missing staff moderation hide/publish UI); Inquiries (missing staff status filter & Close/Reopen UI, missing `device_type` on public forms); Multi-device `RepairOrderService::summary()` (missing `approved_unpaid` & customer portal order total); Audit Trail (missing failed logins, backup downloads, CSV exports, pagination) |
| **Disconnected from Other Modules** | Consumed `RepairTicketPart` rows vs. Approved Quotation `Invoice` line items; `monthly_revenues` & Analytics hardcoded numbers vs. actual settled `invoices`; Warranty records vs. Customer Portal & Repair Rework; Cancelled/Unrepairable closure vs. Inventory part return; `RolePermission` matrix vs. hardcoded Policy role checks |
| **Duplicated** | Dual multi-device models (`RepairOrder`+`RepairTicket` vs. `RepairTicketDevice`); Dual Cashier checkouts (`/invoices/{id}` vs. `/repair-orders/{id}`); 4 separate Technician Assignment surfaces; Duplicate `Edit due date` / `Claim` / `Assign` / `Documents` controls on `repairs/show.blade.php`; Duplicate inquiry tracking views (`portal/track` vs. orphaned `portal/inquiry-track`) |
| **Unnecessary / Dead Code** | `/staff/devices` standalone page (redundant read-only list); `POST /repairs/quick` (unsafe hardcoded phone); `staff/gallery.blade.php` & `AdminController::*GalleryPost`; `CustomerPortalController::submitInquiry()`; `portal/inquiry-track.blade.php`; dead Manager `@else` ternary branches in `layouts/staff.blade.php` |
| **Implemented Incorrectly** | `RepairStatusUpdatedMail` ready-for-pickup check (`'Ready for pickup'` lowercase); `CustomerReplyMail` (`JOB-` URL); `/parts` "Use for Repair" (numeric `id` 404); `/storage/./repair-photos/` path guard; `InventoryController::serializePart()` & `parts.blade.php` cost leak; `Warranty::isActive()` off-by-one expiry; `staff/technicians.blade.php` lowercase Ready filter; `staff/warranty.blade.php` `$device->brand`/`model`; `SupplierController::storePurchase()` 0% markup clobber; `reports.blade.php:71` dynamic Tailwind grid |
| **Missing but Essential** | Second-factor Customer Portal verification + `/track` throttling; `EnsureUserIsActive` session revocation; Review moderation controls; Mandatory QC stage enforcement; Part disposition on cancel/unrepairable; Unified Cashier checkout with change calculator & receipt print/email; Live invoice-backed revenue/analytics reports; QR code on `order-receipt.blade.php` |
| **Useful but Optional** | Deposits / partial payments per single device; Soft stock reservation during `Awaiting Customer Approval`; Per-service tiered warranty durations; Automated SMS notifications; DomPDF server-side PDF attachments (current Blade print views work if print UX is fixed) |

### Assumptions Requiring Client Confirmation
1. **Who handles walk-in intake & customer registration?** Currently only **Technicians and Administrators** can create customers and register devices (`CustomerPolicy`, `RepairTicketPolicy`), while Cashiers and Managers cannot. Confirm whether Cashiers/Front Desk should perform intake or if Technicians genuinely handle drop-off.
2. **Walk-in email & address policy:** Are Email and full Barangay-level PSGC address truly mandatory for every walk-in customer, or should Email be optional (phone-only walk-ins) with a default shop city?
3. **Self-approval separation of duties:** May a Technician record `Staff Assisted` customer approval for their own quotation, or must approvals be confirmed via Customer Portal / Manager / Cashier / signed slip?
4. **Deposits / partial payments on a single device:** Does the shop accept down payments (e.g., 50% deposit before ordering expensive parts), or is payment strictly 100% upon completion?
5. **Warranty policy rules:** Confirm (a) flat 90-day coverage vs. tiered coverage (e.g., LCD/Battery/Board/Liquid damage = no warranty), (b) whether warranty rework resets or preserves the original expiry date, (c) whether approved claims should auto-create a ₱0.00 rework job with `warranty_replacement` stock tracking, and (d) which roles may file and approve/reject/resolve claims.
6. **Legacy `RS-xxxx` & `RepairTicketDevice` data:** Are there live historical records without a `RepairOrder`, or can legacy paths be migrated into `RepairOrder` and retired?

---

## 10. Recommended Prioritized Implementation Plan

> **Audit-First Notice:** No application code has been modified. Please review and approve this plan (and clarify the assumptions above) before implementation begins.

### Phase 0 — Immediate Security & Data-Exposure Blockers (Priority: P0 | Complexity: Low–Medium | Impact: High)
*Dependencies: None. Must complete before any UAT or external network exposure.*
1. **Fix Private Media Storage & Bypass (`CRIT-01`):** Migrate `public/repair-photos/` & `storage/app/public/repair-photos/` into `storage/app/private/repair-photos/`, normalize `realpath()` before prefix checks in `routes/web.php:223-241`, add `DIRECTORY_SEPARATOR` boundary, add `nosniff`/`no-store` to inquiry attachments.
2. **Harden Customer Portal Auth (`CRIT-02`):** Add `throttle:30,1` to `GET /track`; require `mobile_last4` (or email OTP) session verification (`hasAccess()`) on `decideQuotation`, `sendMessage`, `reviews.store/update`, photos, and legacy `RS-` lookups.
3. **Fix RBAC & Auth Gaps (`CRIT-03`, `CRIT-04`, `CRIT-05`, `HIGH-05`):** Add `EnsureUserIsActive` middleware + session revocation on user update; restrict `UserPolicy` & `togglePermission` to `Administrator`; strip `cost_price`/`markup_percent` for Technicians in `InventoryController::serializePart()` & `parts.blade.php`; scope `RepairOrderController::authorizeView()` for Cashiers.
4. **Secure Secrets & Backups (`CRIT-10`):** Encrypt `mail_password` at rest, exclude secrets from shared view settings, disable/encrypt emailed DB dumps, fix `BackupService` error handling/SQLite path/restore validation, and add `downloadBackup` audit logging.

### Phase 1 — Core Business Workflow, Inventory & Financial Integrity (Priority: P1 | Complexity: Medium–High | Impact: High)
*Dependencies: Client confirmation on Assumptions #3, #4, #5.*
5. **Fix Broken Customer Emails & Transaction Events (`CRIT-08`, `HIGH-06`, `MED-07`):** Fix `$ticket->isReadyForPickup()` in `RepairStatusUpdatedMail` + templates; fix `$ticket->trackingReference()` + `device` param in `CustomerReplyMail`; wrap all 5 remaining `RepairStatusUpdated` dispatches in `DB::afterCommit()`; enforce `notification_channel` & `configureMailer()` consistently.
6. **Fix Inventory-Repair Integration & Concurrency (`CRIT-06`, `CRIT-07`, `HIGH-02`, `HIGH-07`):** Fix `/parts` "Use for Repair" to post `ticket_number` + `operation_key`; require part return/damaged disposition on `cancelTicket()` and `Unrepairable`; reconcile/itemize `RepairTicketPart` on invoices with variance warning; lock `StockCount` inside `DB::transaction()` in `finalizeCount()`; wrap `SupplierController::storePurchase()` in `DB::transaction()` and preserve `0%` markup.
7. **Enforce Quality Checking Stage (`HIGH-01`):** Require `In Progress` → `Testing` (`Quality Checking`) → `Ready for Pickup` on backend, add lightweight functional check fields + failed-QC reason returning to `In Progress`, and enforce `STATUS_TRANSITIONS` on `updateDeviceStatus()`.
8. **Fix Revenue, Analytics & Operational KPIs (`CRIT-09`, `HIGH-04`, `HIGH-10`, `MED-08`):** Replace seeded `monthly_revenues` & hardcoded Analytics Q1–Q4 with live `invoices` / `repair_tickets` queries; add `approved_unpaid` & `combined_estimates` to `RepairOrderService::summary()`; fix `HandlePaymentRecorded` missing `AuditLog`; centralize `RepairTicket` status scopes to fix `/technicians`, `/dashboard`, and sidebar badge counts; fix `customersReport` repeat-customer count and inventory report aggregation before `limit(150)`.
9. **Close Warranty & Review Loops (`HIGH-03`, `HIGH-08`):** Fix `Warranty` off-by-one expiration, atomic `WC-###` sequence, blank `device->brand_model`, and sidebar links; add linked ₱0.00 Warranty Rework job flow (per client policy); add Review Hide/Restore moderation controls & prevent customer edits from unhiding moderated reviews.

### Phase 2 — Cashier, Intake, Inquiry & Portal UX Streamlining (Priority: P2 | Complexity: Medium | Impact: High)
*Dependencies: Phase 1 complete.*
10. **Unify Cashier Checkout (`MED-04`):** Upgrade `repairs/order.blade.php` with itemized charges, live change calculator, auto-checked single device, pre-filled customer recipient, print/email receipt buttons, signature pad, and submit-locking; route all Cashier links consistently to `repair-orders.show`.
11. **Fix Validation Toasts, Navigation & Submit Locks (`MED-03`, `MED-05`, `MED-16`, `LOW-01`–`LOW-03`):** Fix `app.js:1449` modal toast suppression + add inline `@error` in modals; fix Manager sidebar dead code & highlight `repair-orders.*`; add global form submit-lock; fix double arrow-key tab skipping, `reports.blade.php:71` grid, and `backups.download` skeleton freeze.
12. **Streamline Walk-In Intake & Customer Deduplication (`HIGH-09`, `MED-14`, `MED-15`):** Add indexed `mobile_normalized` (unifying `09` & `+639`) + duplicate validation on `CustomerController::update()`; warn instead of silently overwriting on intake match; make walk-in email optional & default PSGC city; make intake submit aside sticky; add QR code to `order-receipt.blade.php`; remove `POST /repairs/quick`.
13. **Improve Customer Portal & Inquiry UX (`HIGH-11`, `MED-11`, `LOW-05`):** Move Approve/Decline CTA above the fold on `/track`, add order-level financial breakdown & sibling "Action needed" badges, fix inquiry Close/Reopen/filter UI + `device_type` + OTP lockout/token TTL, remove hardcoded `"Gmail"` & shop address strings.

### Phase 3 — Database Hardening, Audit Completeness & Dead-Code Cleanup (Priority: P3 | Complexity: Low–Medium | Impact: Medium)
*Dependencies: Phases 0–2 complete.*
14. **Schema & Audit Hardening (`MED-01`, `MED-02`, `MED-06`, `MED-09`, `MED-10`, `MED-13`, `LOW-04`):** Remove silent SQLite fallback; add `SoftDeletes` to `User`/`Customer` & protect `repair_assignments` FKs; add missing SQLite/MySQL indexes & unique constraints; add per-user notification read states; log failed logins/logouts/exports; neutralize CSV formulas; paginate unbounded index queries; remove orphaned dead views/methods (`staff/gallery.blade.php`, `portal/inquiry-track.blade.php`, `CustomerPortalController::submitInquiry()`).

---

## 11. Final Readiness Assessment

| Stage | Verdict | Evidence & Remaining Blockers |
|---|---|---|
| **Capstone Demonstration** | **CONDITIONALLY READY** | Core multi-device `RepairOrder` workflow, PSGC intake, inquiry OTP chat, inventory barcode scanning, partial approval, and partial pickup work cleanly and 126 automated tests pass. **Blockers to fix even for demo:** `CRIT-06` (`/parts` "Use for Repair" 404), `CRIT-08` (Ready-for-Pickup email casing & `JOB-` reply link), `CRIT-09` (hardcoded Analytics Q1–Q4), `HIGH-03` (blank `()` warranty device dropdown & missing Manager/Tech sidebar links), and `MED-04` (Cashier `order.blade.php` missing change calculator). |
| **User Acceptance Testing (UAT)** | **NOT READY** | Real staff testing will immediately hit the `/parts` 404 (`CRIT-06`), missing Manager sidebar links (`MED-05`), swallowed validation errors inside modals (`MED-03`), blank warranty dropdown (`HIGH-03`), `Ready` counts stuck at `0` on `/technicians` (`HIGH-10`), missing change calculator on `/repair-orders/{id}` (`MED-04`), and trapped stock on cancelled repairs (`CRIT-07`). Complete **Phase 0 + Phase 1** before UAT. |
| **Actual Repair Shop Operations** | **NOT READY** | Cannot safely run daily shop money/stock operations while cancelled tickets trap consumed stock (`CRIT-07`), invoices ignore consumed part variances (`HIGH-02`), Quality Checking can be bypassed (`HIGH-01`), Revenue/Analytics reports show fabricated/seeded numbers (`CRIT-09`), Technicians see confidential purchase costs (`CRIT-05`), and warranty claims have no rework/duplicate-billing protection (`HIGH-03`). Complete **Phases 0, 1, and 2** first. |
| **Production Deployment** | **NOT READY (BLOCKED)** | Severe exploitable security flaws block public internet deployment: unauthenticated private photo access (`CRIT-01`), unverified reference-only quotation approval & review hijacking (`CRIT-02`), deactivated users retaining sessions (`CRIT-03`), `UserPolicy` privilege escalation (`CRIT-04`), plaintext `mail_password` & unencrypted emailed DB dumps (`CRIT-10`), `APP_DEBUG=true` / `SESSION_ENCRYPT=false`, and silent MySQL→SQLite fallback (`MED-01`). All **Phase 0–3** items plus real browser cross-device E2E verification are required before go-live. |
