# 02 — System Context Diagram

## 1. Overview

The **System Context Diagram** (C4 Level 1) defines the boundary of the **iRepairLink** application and shows all human actors and external systems interacting with it, based strictly on implemented routes, controllers, services, and configuration files.

---

## 2. Mermaid System Context Diagram

```mermaid
flowchart TB
    Customer(["Customer"])
    Tech(["Technician"])
    Cashier(["Cashier"])
    Manager(["Shop Manager"])
    InvStaff(["Inventory Staff"])
    Admin(["Administrator"])

    subgraph Boundary["iRepairLink System"]
        Portal["Customer Portal"]
        Workspace["Staff Workspace"]
        Scheduler["Backup Scheduler"]
    end

    SMTP["SMTP Mail Server"]
    S3[("Amazon S3")]
    BrowserHW["Camera / Scanner"]
    Printer["Receipt / Tag Printer"]

    Customer -->|"Track & Message"| Portal
    Portal -->|"Send Emails"| SMTP
    SMTP -->|"Deliver Updates"| Customer

    Tech -->|"Intake, Quote & Repair"| Workspace
    Cashier -->|"Payment & Release"| Workspace
    Manager -->|"Read-Only Monitor"| Workspace
    InvStaff -->|"Stock & Suppliers"| Workspace
    Admin -->|"Users, RBAC & Config"| Workspace

    Workspace -->|"Scan Codes"| BrowserHW
    Workspace -->|"Print Slips & Receipts"| Printer
    Workspace -->|"Transactional Mail"| SMTP
    Scheduler -->|"Email DB Backup"| SMTP
    Scheduler -->|"Upload Backup"| S3
```

---

## 3. Actors & System Boundaries

### 3.1 Human Actors (Verified in `User::ROLES` & `CustomerPortalController`)

| Actor | Authentication Mechanism | Primary Responsibilities in Current System |
|---|---|---|
| **Walk-in Customer** | Passwordless tuple verification (`ticket_number` + `customers.mobile_last4`) on `/track` | Tracks live repair progress (`0%`–`100%`), views quotation amount/status and payment status, views before/during/after photos, and exchanges messages/attachments with shop staff. Approves/declines quotations verbally/in-person at the counter (recorded by Technician). |
| **Technician** | Staff email + bcrypt password (`is_active = true`) | Registers walk-in customers and devices (`repairs.create`), records customer-reported previous repair history, performs technical inspection/diagnosis, prepares initial & revised quotations, records customer approval/decline, attaches parts, uploads photos, updates repair statuses up to `Ready for pickup`, and files warranty claims. Scoped strictly to assigned tickets (`technician_id === user.id`). |
| **Cashier** | Staff email + bcrypt password (`is_active = true`) | Monitors `Ready for pickup` + `Approved` payment queue (`/invoices?tab=queue`), collects counter payments (`Cash`, `GCash`, `Bank transfer`), prints/emails official receipts, and completes device release with optional handover signature (`Released`). Has read-only access to warranties. Blocked from repairs, customers, devices, inventory, and suppliers. |
| **Shop Manager** | Staff email + bcrypt password (`is_active = true`) | Strictly **read-only monitoring** across Dashboard, Repairs, Devices, Customers, Parts Inventory, Suppliers, Invoices, Warranty, Technicians, Reports (with CSV export), Audit Trail, and Notifications. Blocked from all operational mutations (`403 Forbidden`). |
| **Inventory Staff** | Staff email + bcrypt password (`is_active = true`) | Full CRUD on `parts`, stock adjustments (`in`/`out`), reorder requests, barcode scan stock-in/out, QR bin label printing, and `suppliers` / `supplier_purchases` management. Blocked from repairs, customers, devices, invoices, and reports. |
| **Administrator** | Staff email + bcrypt password (`is_active = true`) | Unrestricted access across all 13 modules: all operational actions (including reassigning technicians, modifying unpaid invoice add-on items, resolving warranty claims) plus Users & Roles (`RolePermission` matrix), Audit Trail, Database Backup/Restore, and Shop/SMTP Settings. |

### 3.2 External Systems & Hardware Interfaces

| External System | Protocol / Mechanism | Direction | Implementation Reference |
|---|---|---|---|
| **SMTP Mail Provider** | SMTP/TLS/SSL (`symfony/mailer` configured dynamically via `EmailService::configureMailer()`) or local `log` / `sendmail` | Outbound | `app/Services/EmailService.php`, `config/mail.php`, `app/Mail/*.php` |
| **Amazon S3 (Optional)** | HTTPS via Laravel Flysystem `s3` disk (`League\Flysystem\AwsS3V3\AwsS3V3Adapter`) | Outbound (Write) | `app/Services/BackupService.php` (`uploadToS3()`), `config/filesystems.php` |
| **Client Camera / BarcodeDetector** | Browser `navigator.mediaDevices.getUserMedia` + `window.BarcodeDetector` | Inbound (Browser -> Form) | `resources/js/app.js` (`barcodeScanner`), `resources/views/partials/scan-modal.blade.php` |
| **Client Printer** | Browser `window.print()` with `.no-print` CSS rules | Outbound (Browser) | `resources/views/staff/intake.blade.php`, `resources/views/repairs/show.blade.php`, `resources/views/invoices/show.blade.php` |

---

## 4. Current Implementation vs. Proposed Improvements

| Aspect | Current Implementation | Proposed Improvement |
|---|---|---|
| **Customer Portal Scope** | Read-only tracking + two-way messaging; quotation approval/decline can only be recorded by Technician in the staff UI. | Optionally add tokenized customer self-service quotation approval/decline links or keep counter/phone confirmation with an OTP/confirmation log for stronger non-repudiation. |
| **External Notification Channels** | `ShopSetting` supports `Email` or `None` only (SMS is not implemented). | Keep `Email` + in-system notifications as primary; if SMS is desired later, introduce a `NotificationChannel` interface rather than embedding SDK calls in listeners. |
| **S3 Dependency Check** | `BackupService::isS3Configured()` checks for `League\Flysystem\AwsS3V3\AwsS3V3Adapter`, which is not listed in `composer.json` `require` (optional dependency). | Document S3 as an optional add-on requiring `league/flysystem-aws-s3-v3`, or surface a clear UI dependency badge on `/backups`. |
