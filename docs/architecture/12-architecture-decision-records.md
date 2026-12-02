# 12 — Architecture Decision Records (ADRs)

This document captures the significant architectural decisions **observed in the existing iRepairLink codebase**, along with their context, trade-offs, and consequences.

---

## ADR-001: Server-Rendered Modular Monolith (Laravel 13 + Blade + Alpine.js)
- **Status:** Accepted (Implemented)
- **Context:** The shop needs a fast, maintainable POS/workshop web app and mobile customer portal operated by a small IT capstone team without managing separate SPA build/deploy pipelines or API token infrastructure.
- **Options Considered:**
  1. Separate React/Vue SPA + Laravel REST API
  2. Laravel Monolith with Blade SSR + Alpine.js + Tailwind CSS v4
- **Decision:** Use Blade SSR with Alpine.js (`resources/js/app.js`) and Tailwind CSS v4 (`vite.config.js`), backed by 11 Controllers and 10 Domain Services.
- **Consequences:**
  - *Pros:* Single codebase, CSRF/session security out-of-the-box, zero API serialization drift, fast page loads with contextual skeleton states.
  - *Cons:* Full-page reloads on navigation and slide-over `?ticket=` drawer opens; harder to add native mobile apps later without building API routes.

---

## ADR-002: Dual-Database Configuration with Automatic MySQL-to-SQLite Fallback
- **Status:** Accepted (Implemented in `config/database.php`)
- **Context:** Local development, automated tests, and portable capstone demos often run in environments where MySQL/MariaDB may not be started, while production/XAMPP deployments target MySQL (`irepairshopsystem`).
- **Decision:** `config/database.php` tests a 1-second PDO connection to `mysql` at boot and automatically falls back to `database/database.sqlite` if MySQL fails. Supplemented by `db:sync-sqlite-to-mysql` and `db:export-sql`.
- **Consequences:**
  - *Pros:* Zero-config demo portability; tests and local runs succeed even when MariaDB is stopped.
  - *Cons:* **Split-brain risk** if MySQL temporarily goes down during live operations (requests silently read/write a stale SQLite file); per-request PDO probe overhead. *(See Recommendations in Doc 13.)*

---

## ADR-003: Hybrid RBAC (Database `RolePermission` Matrix + Code-Level Laravel Policies)
- **Status:** Accepted (Implemented in `RolePermission.php` & `app/Policies/`)
- **Context:** The shop requires strict separation of duties (e.g., Technicians must not collect payments or access other technicians' tickets; Cashiers must not alter repairs, inventory, or invoice prices; Shop Manager must be strictly read-only) while allowing Administrators to toggle module visibility per role.
- **Decision:** Combine a configurable `role_permissions` table (`RolePermission::DEFAULT_MATRIX`) with 6 Eloquent Policies (`RepairTicketPolicy`, `InvoicePolicy`, `CustomerPolicy`, `PartPolicy`, `WarrantyPolicy`, `UserPolicy`).
- **Consequences:**
  - *Pros:* Strong defense-in-depth for core financial and ticket-ownership boundaries (`BusinessWorkflowSecurityTest`).
  - *Cons:* Hard-coded role guards in Policies (`!$user->isCashier()`, `$user->isManager()`) shadow admin toggles made in `/users` for several modules.

---

## ADR-004: Separation of Customer-Reported History, Technical Diagnosis, and Versioned Quotations
- **Status:** Accepted (Implemented via `2026_11_23_000001_add_repair_history_and_quotations_tables.php`)
- **Context:** Mixing customer claims about prior repairs with confirmed technician findings causes diagnostic confusion, and overwriting repair estimates destroys auditability when additional faults are discovered mid-repair.
- **Decision:**
  - Store customer-reported prior repairs in `device_repair_histories` linked to both `device_id` and `repair_ticket_id`.
  - Store estimates in `repair_quotations` with an immutable `version` counter (`UNIQUE(repair_ticket_id, version)`), requiring `revision_reason` when `version > 1`.
  - Track 3 separate status dimensions on tickets/UI: Repair Status, Quotation Status, and Payment Status.
- **Consequences:**
  - *Pros:* Returning devices preserve historical records across visits; declined revisions cleanly revert to the prior approved quotation without losing authorization; `technician_remarks` stay hidden from customers.
  - *Cons:* Legacy pricing fields (`agreed_estimate`, `labor_cost`, `service_fee`, `discount`) remain on `repair_tickets` alongside `repair_quotations`, creating dual fields to keep synchronized.

---

## ADR-005: Immutable Counter Invoices Locked to Approved Quotations with Pessimistic Locking
- **Status:** Accepted (Implemented in `InvoicePaymentService.php`)
- **Context:** Cashiers must not arbitrarily discount or alter approved repair totals at the counter, and double-clicks/concurrent requests must never record duplicate payments or release unpaid devices.
- **Decision:**
  - Enforce `InvoicePolicy::recordPayment` & `releaseDevice` for Cashier/Admin only on `Ready for pickup` + `Approved` tickets.
  - Execute `recordPayment()` and `releaseDevice()` inside `DB::transaction()` with `lockForUpdate()`.
  - Lock `invoice.total_due` to `ticket.approved_amount` and reject mutations once `payment_status === 'Paid'`.
- **Consequences:**
  - *Pros:* Prevents underpayment, duplicate payments, and premature device release; guarantees auditability via `processed_by_user_id` and `released_by_user_id`.
  - *Cons:* Currently `syncInvoiceForTicket()` builds line items solely from `RepairQuotation` totals when an approved quotation exists, omitting `RepairTicketPart` rows and Admin `addon` items from the itemized breakdown.

---

## ADR-006: Passwordless Customer Tracking via Reference Number + Mobile Last-4 Tuple
- **Status:** Accepted (Implemented in `CustomerPortalService.php`)
- **Context:** Walk-in repair customers should not be forced to create passwords or remember logins just to check repair status or send a photo.
- **Decision:** Authenticate portal lookups on `/track` using `(UPPER(ticket_number), customers.mobile_last4)` where `mobile_last4` is automatically extracted in `Customer::booted()`.
- **Consequences:**
  - *Pros:* Frictionless UX; QR code on printed intake slip links directly to `/track`.
  - *Cons:* A 4-digit PIN space (`0000`–`9999`) combined with sequential ticket numbers (`RS-2041`, `RS-2042`) is vulnerable to brute-force enumeration without rate limiting.

---

## ADR-007: Zero-Dependency Server-Side SVG QR Codes & Vector Release Signatures
- **Status:** Accepted (Implemented in `QrCodeService.php` & `signaturePad` in `app.js`)
- **Context:** Avoid external SaaS QR APIs (privacy/offline resilience) and heavy third-party PHP/JS libraries for QR generation and signature capture.
- **Decision:** Implement pure-PHP Reed-Solomon QR encoding (`QrCodeService::generateSvg()`) and store pointer-captured release signatures as compact SVG path strings in `repair_tickets.signature_svg_path`.
- **Consequences:**
  - *Pros:* Works offline, renders crisply in print/HTML, zero external runtime dependencies.
  - *Cons:* `QrCodeService` caps URLs at QR Version 5 (`106` bytes max payload), which could truncate very long deployment domain URLs.

---

## ADR-008: Dynamic Runtime SMTP Configuration & Dual-Channel Off-Site Backups
- **Status:** Accepted (Implemented in `EmailService.php`, `BackupService.php`, `routes/console.php`)
- **Context:** Shop administrators need to configure Gmail/SMTP credentials and off-site backup schedules through the UI (`/settings`, `/backups`) without editing `.env` files on hosting servers.
- **Decision:** Store `mail_*` and `backup_*` keys in `shop_settings`, apply them dynamically via `Config::set()` + `Mail::purge()`, and run `backup:offsite` via Laravel's daily scheduler (supporting Email attachments and optional S3).
- **Consequences:**
  - *Pros:* Self-service administration; graceful failure handling (`try/catch` logs `SystemNotification` instead of crashing workflows).
  - *Cons:* `mail_password` is stored in plaintext inside `shop_settings.value` rather than Laravel `Crypt::encryptString()`.
