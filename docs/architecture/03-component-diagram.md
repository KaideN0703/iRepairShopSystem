# 03 — Component Diagram

## 1. Overview

This document decomposes **iRepairLink** into its concrete runtime software components across Presentation, Routing/Authorization, Controllers, Domain Services, Events/Listeners, Persistence, and Infrastructure, tracing exact dependencies observed in the codebase.

---

## 2. Mermaid Component Diagram

```mermaid
flowchart TB
    subgraph Presentation["Presentation Layer"]
        AuthViews["Auth Views"]
        PortalView["Portal View"]
        StaffLayout["Staff Layout & Drawer"]
        StaffModules["Module Views (16)"]
        AlpineJS["Alpine.js Modules"]
    end

    subgraph Security["Routing & Security"]
        WebRoutes["Web Routes (72)"]
        AuthMW["Auth Middleware"]
        Policies["Policies (6)"]
        RBAC["RolePermission Matrix"]
        ViewComposer["View Composer"]
    end

    subgraph Controllers["Controllers (11)"]
        AuthCtrl["AuthController"]
        DashCtrl["DashboardController"]
        RepairCtrl["RepairTicketController"]
        CustCtrl["CustomerController"]
        PortalCtrl["CustomerPortalController"]
        InvCtrl["InvoiceController"]
        PartCtrl["InventoryController"]
        SupCtrl["SupplierController"]
        WarCtrl["WarrantyController"]
        TeamCtrl["TeamReportController"]
        AdmCtrl["AdminController"]
    end

    subgraph Services["Domain Services (10)"]
        RepairSvc["RepairTicketService"]
        InvPaySvc["InvoicePaymentService"]
        StockSvc["InventoryService"]
        PortalSvc["CustomerPortalService"]
        WarSvc["WarrantyService"]
        AuditSvc["AuditService"]
        EmailSvc["EmailService"]
        BackupSvc["BackupService"]
        ReportSvc["ReportAnalyticsService"]
        QrSvc["QrCodeService"]
    end

    subgraph AsyncEvents["Events & Mail"]
        EvBus["Event Dispatcher"]
        Listeners["Listeners (5)"]
        Mailables["Mailables (6)"]
        CronCmd["Console Commands (3)"]
    end

    subgraph DataInfra["Data & Storage"]
        Models["Eloquent Models (24)"]
        DB[("MySQL / SQLite")]
        Storage["Local Storage"]
        SMTP["SMTP Server"]
        S3[("Amazon S3")]
    end

    AuthViews & PortalView & StaffLayout & StaffModules --> WebRoutes
    AlpineJS --> StaffModules & PortalView

    WebRoutes --> AuthMW --> Controllers
    ViewComposer --> StaffLayout & QrSvc & Models

    Controllers --> Policies --> RBAC
    Controllers --> Services

    RepairSvc --> AuditSvc & StockSvc & InvPaySvc
    InvPaySvc & StockSvc & WarSvc & EmailSvc --> AuditSvc
    BackupSvc --> AuditSvc & EmailSvc

    RepairSvc & InvPaySvc & StockSvc & PortalSvc & AuthCtrl --> EvBus
    EvBus --> Listeners --> Mailables & WarSvc & AuditSvc & Models
    Mailables & EmailSvc --> SMTP

    Services --> Models --> DB
    RepairSvc & PortalSvc & BackupSvc --> Storage
    BackupSvc --> S3
    CronCmd --> BackupSvc & EmailSvc
```

---

## 3. Component Catalog & Communication Contracts

### 3.1 Controllers -> Services Mapping

1. **`AuthController`** (`app/Http/Controllers/AuthController.php`):
   - Uses Laravel's `Auth::attempt(['email', 'password', 'is_active' => true], $remember)` and regenerates session IDs on login (`$request->session()->regenerate()`).
   - Emits Laravel's `Illuminate\Auth\Events\Login`, handled by `RecordUserLoginAudit` -> `AuditService`.

2. **`DashboardController`** (`app/Http/Controllers/DashboardController.php`):
   - Aggregates role-tailored metrics: bench status tiles (Technician/Manager/Admin), technician workload (Manager/Admin), payment & release queues (Cashier/Manager/Admin), low-stock parts (Inventory/Tech/Manager/Admin), and YTD income series via `ReportAnalyticsService`.
   - `scanLookup()` dispatches barcode/QR scans either to `invoices.show` (Cashier), `repairs.show` (Tech/Manager/Admin), or `parts.index` / `InventoryService::adjustStock()` (Inventory/Admin).

3. **`RepairTicketController`** (`app/Http/Controllers/RepairTicketController.php`):
   - Uses `RepairTicketPolicy` (`viewAny`, `view`, `create`, `update`, `manageQuotation`) and delegates to `RepairTicketService`, `QrCodeService`, and `EmailService`.
   - Note: `viewPhoto(RepairTicketPhoto $photo)` serves image files from candidate paths (`storage/app/public`, `public/storage`, `public/repair-photos`) or falls back to an inline placeholder SVG.

4. **`CustomerController`** (`app/Http/Controllers/CustomerController.php`):
   - Uses `CustomerPolicy` (`viewAny`, `create`, `update`) and `AuditService`. Prevents duplicate customer records by matching normalized email (case-insensitive) or normalized mobile digits (>= 7 digits).

5. **`CustomerPortalController`** (`app/Http/Controllers/CustomerPortalController.php`):
   - Public (unauthenticated) controller delegating to `CustomerPortalService` for `RS-XXXX` + `mobile_last4` lookup and customer message/photo submission.

6. **`InvoiceController`** (`app/Http/Controllers/InvoiceController.php`):
   - Uses `InvoicePolicy` (`viewAny`, `view`, `modifyItems`, `recordPayment`, `releaseDevice`) and delegates to `InvoicePaymentService` and `EmailService`.

7. **`InventoryController`** (`app/Http/Controllers/InventoryController.php`):
   - Uses `PartPolicy` (`viewAny`, `create`, `update`, `delete`) and delegates to `InventoryService` and `QrCodeService`.

8. **`SupplierController`** (`app/Http/Controllers/SupplierController.php`):
   - Authorizes via inline `hasModuleAccess('Suppliers')` for read and `($user->isInventoryStaff() || $user->isAdministrator()) && hasModuleAccess('Suppliers')` for writes. Writes directly via Eloquent (`Supplier`, `SupplierPurchase`) + `AuditService`.

9. **`WarrantyController`** (`app/Http/Controllers/WarrantyController.php`):
   - Uses `WarrantyPolicy` (`viewAny`, `create`, `update`) and delegates to `WarrantyService`.

10. **`TeamReportController`** (`app/Http/Controllers/TeamReportController.php`):
    - Manages `/technicians` and `/reports` (including streamed CSV downloads via `ReportAnalyticsService::toCsv()`).
    - `storeTechnician()` checks `UserPolicy::create`; `updateTechnician()` checks `$request->user()->isAdministrator()`.

11. **`AdminController`** (`app/Http/Controllers/AdminController.php`):
    - Manages Notifications, Users & Roles (`RolePermission::toggle`), Audit Trail, Backups (`BackupService`), and Shop/SMTP Settings (`EmailService`, `ShopSetting`).

---

## 4. Service-to-Service Dependency Graph

| Service | Depends On | Called By |
|---|---|---|
| `RepairTicketService` | `AuditService`, `InventoryService`, `InvoicePaymentService` | `RepairTicketController` |
| `InvoicePaymentService` | `AuditService` | `InvoiceController`, `RepairTicketService` |
| `InventoryService` | `AuditService` | `InventoryController`, `DashboardController`, `RepairTicketService` |
| `WarrantyService` | `AuditService` | `WarrantyController`, `HandleRepairStatusUpdated` |
| `EmailService` | `AuditService` | `AppServiceProvider`, `AdminController`, `RepairTicketController`, `InvoiceController`, `BackupService`, `routes/console.php` |
| `BackupService` | `AuditService`, `EmailService` (via `app()`) | `AdminController`, `RunOffsiteBackupCommand` |
| `CustomerPortalService` | — | `CustomerPortalController` |
| `ReportAnalyticsService` | — | `DashboardController`, `TeamReportController`, `AdminController` |
| `QrCodeService` | — | `AppServiceProvider`, `RepairTicketController`, `InventoryController` |
| `AuditService` | — | Nearly all Services & Controllers + `HandlePaymentRecorded`, `RecordUserLoginAudit` |

---

## 5. Current Implementation vs. Proposed Improvements

| Aspect | Current Implementation | Proposed Improvement |
|---|---|---|
| **Service Injection Consistency** | `BackupService` resolves `EmailService` via service locator `app(EmailService::class)` inside `runOffsiteBackup()`; `SupplierController` writes models directly without a `SupplierService`. | Use uniform constructor dependency injection across all Services and extract `SupplierService` (or fold supplier procurement into `InventoryService`) for consistency. |
| **Authorization Consistency** | Mix of Laravel Policies (`Gate::authorize`), inline `abort_unless($user->hasModuleAccess(...))`, and missing auth checks (`AdminController::notifications()`). | Standardize every controller endpoint behind Laravel Policies or dedicated route middleware (`module:<name>`) so no endpoint can accidentally omit authorization. |
| **Photo Serving Architecture** | `RepairTicketService::uploadPhoto()` copies every photo to 3 separate paths (`storage/app/public`, `public/repair-photos`, `public/storage/repair-photos`) as a hosting workaround, and `routes/web.php` also defines a `/storage/{path}` fallback. | Consolidate storage to a single disk (`public` or private disk served through an authorized controller) and remove redundant file triple-copying. |
