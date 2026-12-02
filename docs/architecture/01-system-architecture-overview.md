# 01 — System Architecture Overview

## 1. Architectural Style & High-Level Design

**iRepairLink** is implemented as a **Layered Modular Monolith** built on **Laravel 13** (`laravel/framework: ^13.17`) and **PHP 8.3+ / 8.4**. Rather than separating frontend and backend into a SPA + JSON REST API, the system uses **Server-Side Rendering (SSR)** via Blade templates enhanced with **Alpine.js** (`^3.17.5`) for client-side interactivity and **Tailwind CSS v4** (`@tailwindcss/vite`) for styling.

All HTTP endpoints (72 registered application routes plus Laravel's `/up` health check) live in `routes/web.php` using stateful session cookies, CSRF protection, and form-based POST/PATCH/PUT/DELETE redirects (PRG — Post/Redirect/Get pattern).

```mermaid
flowchart TB
    subgraph Client["Client Tier"]
        StaffUI["Staff Workspace\n(Blade + Alpine.js)"]
        PortalUI["Customer Portal\n(/track)"]
    end

    subgraph App["Application Tier (Laravel 13)"]
        Router["Web Router"]
        AuthZ["Policies & RBAC"]
        Controllers["Controllers (11)"]
        ViewComp["View Composer"]
        Services["Services (10)"]
        Events["Events & Listeners"]
        Mail["Mailables (6)"]
        Console["Scheduler & Commands"]
    end

    subgraph Data["Data & External Tier"]
        DB[("MySQL / SQLite\n(31 Tables)")]
        FS["Local Storage"]
        S3[("Amazon S3")]
        SMTP["SMTP Server"]
    end

    StaffUI -->|"Session + CSRF"| Router
    PortalUI -->|"HTTP Lookup / Msg"| Router
    Router --> AuthZ --> Controllers
    Controllers --> Services
    Controllers --> ViewComp
    Services --> DB
    Services --> FS
    Services --> Events
    Events --> Mail --> SMTP
    Events --> Services
    Events --> DB
    Console --> Services
    Services --> S3
```

---

## 2. Existing Backend Structure

The backend follows a **Controller -> Policy/Gate -> Service -> Eloquent Model** architecture, supplemented by **Events/Listeners** for cross-cutting side effects (notifications, emails, warranties, login audit).

### 2.1 Directory & Module Responsibilities

| Layer / Directory | Key Files | Architectural Responsibility |
|---|---|---|
| **Bootstrap & Routing** | `bootstrap/app.php`, `routes/web.php`, `routes/console.php` | Configures web/console routing, `/up` health endpoint, JSON exception rendering for `api/*`, 72 web routes, and daily `backup:offsite` schedule. |
| **Service Provider** | `app/Providers/AppServiceProvider.php` | Configures dynamic SMTP settings on boot (`EmailService::configureMailer()`), creates `public/storage` symlink if missing, and attaches a View Composer to `layouts.staff` for sidebar counts (`$openRepairsCount`, `$paymentQueueCount`, `$lowStockCount`, `$unreadNotificationsCount`), `$portalQr`, and `$drawerTicket`. |
| **Controllers** (`app/Http/Controllers/`) | `AuthController`, `DashboardController`, `RepairTicketController`, `CustomerController`, `CustomerPortalController`, `InvoiceController`, `InventoryController`, `SupplierController`, `WarrantyController`, `TeamReportController`, `AdminController` | Handle HTTP input validation, invoke `Gate::authorize()` or `abort_unless()`/`hasModuleAccess()`, delegate business transactions to Services, and return Blade views, redirects with flash messages, CSV streams, or binary file downloads. |
| **Services** (`app/Services/`) | `RepairTicketService`, `InvoicePaymentService`, `InventoryService`, `CustomerPortalService`, `WarrantyService`, `EmailService`, `AuditService`, `BackupService`, `QrCodeService`, `ReportAnalyticsService` | Encapsulate domain rules, `DB::transaction()` boundaries, pessimistic row locks (`lockForUpdate()`), state transitions, invoice synchronization, QR SVG generation, analytics aggregation, and backup dumps. |
| **Policies** (`app/Policies/`) | `CustomerPolicy`, `InvoicePolicy`, `PartPolicy`, `RepairTicketPolicy`, `UserPolicy`, `WarrantyPolicy` | Enforce fine-grained role + ownership + state checks (e.g., Technician assigned-only access, Manager read-only enforcement, Cashier payment-queue gating, Released ticket immutability). |
| **Models** (`app/Models/`) | 24 Eloquent Models | Define table mappings, attribute casts, `getRouteKeyName()` (`ticket_number` on `RepairTicket`, `invoice_number` on `Invoice`), Eloquent relationships, status constants, and domain helper methods (`isEligibleForPayment()`, `isEligibleForRelease()`, `RolePermission::isAllowed()`). |
| **Events & Listeners** (`app/Events/`, `app/Listeners/`) | 4 Events, 5 Listeners (`RecordUserLoginAudit` listens to `Illuminate\Auth\Events\Login`) | Decouple side effects: status emails, in-app `SystemNotification` creation, automatic `Warranty` activation on `Released`, receipt emailing, low-stock alerts, and login audit logging. |
| **Mailables** (`app/Mail/`) | `RepairStatusUpdatedMail`, `PaymentReceiptMail`, `CustomerReplyMail`, `LowStockAlertMail`, `DatabaseBackupMail`, `TestEmailMail` | Render HTML + plain-text Blade emails (`resources/views/emails/`) using shop settings from `ShopSetting::allKeyed()`. |
| **Console Commands** (`app/Console/Commands/`) | `RunOffsiteBackupCommand`, `ExportMysqlSql`, `SyncSqliteToMysql` | Automate off-site backups (`backup:offsite`), export SQL dumps (`db:export-sql`), and migrate SQLite data to MySQL (`db:sync-sqlite-to-mysql`). |

### 2.2 Detailed Responsibility Matrix by Backend Module

| Module | Controller | Primary Service(s) | Primary Model(s) | Policy |
|---|---|---|---|---|
| **Authentication** | `AuthController` | — (Laravel `Auth` facade) | `User`, `AuditLog` | `guest` / `auth` middleware |
| **Dashboard & Scanner** | `DashboardController` | `ReportAnalyticsService`, `InventoryService` | `RepairTicket`, `Invoice`, `Part`, `AuditLog`, `User` | Inline role + `hasModuleAccess()` |
| **Walk-in Intake, Repairs & Quotations** | `RepairTicketController` | `RepairTicketService`, `QrCodeService`, `EmailService` | `RepairTicket`, `Device`, `DeviceRepairHistory`, `RepairQuotation`, `RepairTicketPart`, `RepairTicketPhoto`, `RepairTicketLog`, `CustomerMessage` | `RepairTicketPolicy` |
| **Customers** | `CustomerController` | `AuditService` | `Customer`, `Device` | `CustomerPolicy` |
| **Customer Portal** | `CustomerPortalController` | `CustomerPortalService` | `RepairTicket`, `Customer`, `CustomerMessage` | Public (`ref` + `mobile_last4` tuple) |
| **Invoices, Payments & Release** | `InvoiceController` | `InvoicePaymentService`, `EmailService` | `Invoice`, `InvoiceItem`, `MonthlyRevenue`, `RepairTicket` | `InvoicePolicy` |
| **Parts Inventory** | `InventoryController` | `InventoryService`, `QrCodeService` | `Part`, `StockMovement`, `Supplier` | `PartPolicy` |
| **Suppliers & Purchases** | `SupplierController` | `AuditService` | `Supplier`, `SupplierPurchase`, `StockMovement` | Inline `hasModuleAccess('Suppliers')` + role check |
| **Warranty & Claims** | `WarrantyController` | `WarrantyService` | `Warranty`, `WarrantyClaim` | `WarrantyPolicy` |
| **Technicians & Reports** | `TeamReportController` | `ReportAnalyticsService`, `AuditService` | `User`, `RepairTicket`, `MonthlyRevenue`, `Part`, `StockMovement`, `Customer` | `UserPolicy` (for create) + inline `isAdministrator()` / `hasModuleAccess()` |
| **Users, RBAC, Audit, Backups, Settings, Notifications** | `AdminController` | `BackupService`, `EmailService`, `AuditService`, `ReportAnalyticsService` | `User`, `RolePermission`, `AuditLog`, `DatabaseBackup`, `ShopSetting`, `SystemNotification` | `UserPolicy` + inline `hasModuleAccess()` (none on notifications) |

---

## 3. Existing Frontend Structure

The frontend is built with **Blade templates** compiled alongside **Vite 8**, **Tailwind CSS v4**, and **Alpine.js 3.17.5**.

### 3.1 Asset Pipeline & Styling (`vite.config.js`, `resources/css/app.css`, `resources/js/app.js`)
- **Entry Points:** `resources/css/app.css` and `resources/js/app.js`, bundled via `laravel-vite-plugin` into `public/build/manifest.json`.
- **Design System (`app.css`):** Custom CSS variables + Tailwind `@theme` tokens (`#F4F2ED` bench paper background, `#0B0B0B` carbon sidebar, `#F5A623` amber accent, `#15211D` primary ink), print media rules (`no-print`), accessible `:focus-visible` outlines, and adaptive `light dark` color-scheme support on auth views.
- **Client-Side State & Components (`resources/js/app.js`):**
  - `Alpine.data('signaturePad')`: Captures pointer events (`pointerdown`/`pointermove`/`pointerup`) into an SVG `<path d="...">` string for optional release handover signatures.
  - `Alpine.data('barcodeScanner')`: Uses `navigator.mediaDevices.getUserMedia` + browser `BarcodeDetector` API (with manual code input fallback) to scan `RS-XXXX` tickets or `P-XXX` part codes.
  - `Alpine.data('intakeBuilder')`: Manages multi-device walk-in intake rows, existing customer/device lookup, previous repair history conditional fields, photo previews via `FileReader`, and live ticket number previews.
  - `Alpine.data('paymentCalculator')`: Computes real-time change due (`amountReceived - effectiveBalance`) in Philippine Pesos (`₱`).
  - `Alpine.data('toastManager')`: Accessible live-region toast queue with countdown progress bars and `<dialog>` suppression.
  - **Contextual Skeleton & Slow-Network Controller:** Intercepts link clicks and form submits to display route-matched skeleton overlays (`auth`, `portal`, `dashboard`, `form`, `detail`, `table`) or top loading bar (`is-bar-loading`).
  - **Native `<dialog>` Directive (`x-modal`) & Accessible Tablists:** Bridges Alpine reactive booleans with `HTMLDialogElement.showModal()`/`close()`, Safari `closedby="any"` polyfill, and roving-tabindex arrow-key navigation on `[role="tablist"]`.

### 3.2 Blade View Organization (`resources/views/`)

| Folder / File | Purpose |
|---|---|
| `layouts/staff.blade.php` | Shared authenticated workspace shell: role-adaptive sidebar, top bar (date, scanner trigger, unread notification badge, settings shortcut), skeleton layer, toast container, slide-over `ticket-drawer`, and `scan-modal`. |
| `auth/` (`login.blade.php`, `forgot-password.blade.php`) | Staff login screen and static administrator-contact password reset notice. |
| `portal/track.blade.php` | Public mobile-first Customer Tracking Portal with lookup form, circular progress ring, 3 tabs (`Progress`, `Photos`, `Messages`), photo lightbox dialog, and image attachment form. |
| `staff/` (14 views) | Role-adapted `dashboard.blade.php`, `intake.blade.php`, `repairs.blade.php`, `devices.blade.php`, `customers.blade.php`, `parts.blade.php`, `suppliers.blade.php`, `invoices.blade.php`, `warranty.blade.php`, `technicians.blade.php`, `reports.blade.php`, `notifications.blade.php`, `users.blade.php`, `audit.blade.php`, `backup.blade.php`, `settings.blade.php`. |
| `repairs/show.blade.php` | Full repair ticket workbench: customer intake & previous repair history, technical inspection/diagnosis, versioned quotations & approval/decline controls, parts attachment, stage photo upload, status workflow, customer chat, activity timeline, and printable device tag. |
| `invoices/show.blade.php` | Invoice / Official Receipt view: approved quotation summary, itemized table, Admin-only add-on modal, Cashier payment form (`Cash`/`GCash`/`Bank transfer`), Step 11 device release & signature pad, printable receipt, and email receipt form. |
| `partials/` | Reusable UI fragments: `ticket-drawer.blade.php` (6-tab slide-over triggered by `?ticket=RS-XXXX`), `scan-modal.blade.php`, `toast.blade.php`, and 4 skeleton layouts (`skeleton-head`, `skeleton-auth`, `skeleton-portal`, `skeleton-staff`). |
| `emails/` | 6 HTML + 6 plain-text email templates plus `emails/layouts/plain.blade.php`. |

---

## 4. How Major Components Communicate

1. **HTTP Request -> Controller -> Policy -> Service:**
   - Every authenticated route passes through Laravel's `auth` middleware (`session` driver backed by `sessions` table).
   - Controllers validate request payloads (`$request->validate(...)`), authorize via `Gate::authorize(...)` or `abort_unless($user->hasModuleAccess(...))`, and call a single-purpose Service method.
2. **Service -> Database (ACID Transactions):**
   - Multi-table mutations (`registerIntake`, `createQuotation`, `recordQuotationDecision`, `updateStatus`, `attachPart`, `removePart`, `adjustStock`, `syncInvoiceForTicket`, `recordPayment`, `releaseDevice`) execute inside `DB::transaction()`.
   - Critical financial transitions (`recordPayment`, `releaseDevice`) acquire row-level locks (`Invoice::query()->lockForUpdate()`).
3. **Service -> Domain Events -> Synchronous Listeners -> Mail/DB:**
   - Services dispatch `RepairStatusUpdated`, `PaymentRecorded`, `LowStockDetected`, and `CustomerMessageSent` via Laravel's `event()` helper.
   - Because listeners do **not** implement `ShouldQueue`, they execute synchronously in the same PHP process—writing `SystemNotification` rows, creating `Warranty` records, logging to `AuditLog`, and invoking `Mail::to(...)->send(...)`.
4. **View Composer Cross-Cutting Injection:**
   - `AppServiceProvider::boot()` attaches a View Composer to `layouts.staff` that queries unread notifications, role-scoped open repair counts, payment queue counts, low-stock counts, active technicians, parts list, and `?ticket=` drawer data on every staff page render.

---

## 5. Current Implementation vs. Proposed Improvements

| Aspect | Current Implementation | Proposed Improvement |
|---|---|---|
| **Frontend-Backend Coupling** | Pure server-rendered Blade + Alpine.js with full-page reloads (including ticket drawer via `?ticket=` URL query reload). | Keep SSR Blade + Alpine.js monolith (fits team size and capstone scope), but optionally fetch `ticket-drawer` partials via `fetch()`/Alpine or HTMX to avoid full-page reload on drawer open/close. |
| **Event & Email Execution** | Synchronous event listeners run SMTP network calls inside HTTP requests (and inside `DB::transaction()` closures). | Implement `ShouldQueue` on mail-sending listeners/mailables and dispatch events via `DB::afterCommit()` so slow/failing SMTP servers never delay or roll back counter transactions. |
| **View Composer Query Load** | `AppServiceProvider` loads all `Part` records (`$inventoryParts`), all `User` technicians, and multiple count queries on *every* staff view render. | Scope `inventoryPartsList` and `sidebarTechnicians` only to pages/modals that actually render the ticket drawer, and cache `ShopSetting::allKeyed()` per request. |
| **Controller Validation Style** | Inline `$request->validate(...)` arrays inside controllers. | Extract dedicated `FormRequest` classes for complex payloads (`StoreRepairIntakeRequest`, `StoreQuotationRequest`) to keep controllers thin. |
