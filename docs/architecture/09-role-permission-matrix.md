# 09 — Role-Based Access Control (RBAC) & CRUD Permission Matrix

## 1. Overview of Authorization Layers

Authorization in **iRepairLink** operates across **three overlapping layers**:

1. **Dynamic Module Matrix (`App\Models\RolePermission` + `role_permissions` table):**
   - Defines 13 modules across 5 roles (`Administrator`, `Shop Manager`, `Technician`, `Inventory Staff`, `Cashier`).
   - Cached per PHP request in `RolePermission::$cache` and invalidated via Eloquent `saved`/`deleted` model events.
   - `Administrator` and `Dashboard` are locked (`RolePermission::isLocked()`).
2. **Laravel Model Policies (`app/Policies/*.php`):**
   - `RepairTicketPolicy`, `CustomerPolicy`, `InvoicePolicy`, `PartPolicy`, `WarrantyPolicy`, `UserPolicy`.
   - Combine `hasModuleAccess()` with **hard-coded role guards**, **ownership checks** (`$repairTicket->technician_id === $user->id`), and **state guards** (`$repairTicket->status !== 'Released'`, `$invoice->isPaid()`).
3. **Controller Inline Guards & Blade Visibility Checks:**
   - `SupplierController`, `TeamReportController`, `DashboardController`, `AdminController`, and `layouts/staff.blade.php` apply additional inline `isCashier()`, `isTechnician()`, `isManager()`, `isAdministrator()`, and `hasModuleAccess()` checks.

---

## 2. Default Module Access Matrix (`RolePermission::DEFAULT_MATRIX`)

| Module | Administrator | Shop Manager | Technician | Inventory Staff | Cashier | Lock Status |
|---|:---:|:---:|:---:|:---:|:---:|---|
| **Dashboard** | Allowed | Allowed | Allowed | Allowed | Allowed | Locked (`Always on`) |
| **Customers** | Allowed | Allowed (Read-Only) | Allowed | Denied | Denied | Toggleable |
| **Repairs** | Allowed | Allowed (Read-Only) | Allowed (Assigned Only) | Denied | Denied | Toggleable |
| **Parts inventory** | Allowed | Allowed (Read-Only) | Allowed (Read-Only) | Allowed | Denied | Toggleable |
| **Suppliers** | Allowed | Allowed (Read-Only) | Denied | Allowed | Denied | Toggleable |
| **Job orders and invoices** | Allowed | Allowed (Read-Only) | Denied | Denied | Allowed (Eligible Queue + Paid) | Toggleable |
| **Warranty** | Allowed | Allowed (Read-Only) | Allowed (View + File Claim) | Denied | Allowed (Read-Only) | Toggleable |
| **Technicians** | Allowed | Allowed (Read-Only) | Denied | Denied | Denied | Toggleable |
| **Reports** | Allowed | Allowed (Read-Only + CSV) | Denied | Denied | Denied | Toggleable |
| **Users and roles** | Allowed | Denied | Denied | Denied | Denied | Locked for Admin only |
| **Audit trail** | Allowed | Allowed (Read-Only) | Denied | Denied | Denied | Toggleable |
| **Backup and restore** | Allowed | Denied | Denied | Denied | Denied | Toggleable |
| **Settings** | Allowed | Denied | Denied | Denied | Denied | Toggleable |

*(All 5 roles also have access to `GET /notifications` and `POST /notifications/read-all` because `AdminController::notifications()` and `markAllNotificationsRead()` have no module permission check.)*

---

## 3. Granular CRUD & Action Permission Matrix (Actual Policy + Controller Enforcement)

Legend: **C** = Create, **R** = Read, **U** = Update, **D** = Delete, **—** = Forbidden (`403` or `false`)

| Entity / Domain Action | Administrator | Shop Manager | Technician | Inventory Staff | Cashier |
|---|---|---|---|---|---|
| **Customers** (`CustomerPolicy`) | **C, R, U** | **R** (All) | **C, R, U** | — | — |
| **Devices** (`RepairTicketController::devices`) | **R** (via intake **C/U**) | **R** (All) | **R** (Devices with own tickets) | — | — |
| **Repair Tickets** (`RepairTicketPolicy`) | **C, R, U** (unless `Released`) | **R** (All) | **C, R, U** (own `technician_id`, unless `Released`) | — | — |
| **Reassign `technician_id`** (`RepairTicketService`) | **U** | — | — | — | — |
| **Repair Quotations** (Prepare & Decide) | **C, U** (unless `Released`) | **R** | **C, U** (own ticket, unless `Released`) | — | — |
| **Repair Parts & Photos & Notes** | **C, R, D** (unless `Released`) | **R** | **C, R, D** (own ticket, unless `Released`) | — | — |
| **Parts Inventory** (`PartPolicy`) | **C, R, U, D** | **R** | **R** (No valuation shown) | **C, R, U, D** | — |
| **Suppliers & Purchases** (`SupplierController`) | **C, R** | **R** | — | **C, R** | — |
| **Invoices — View** (`InvoicePolicy`) | **R** (All) | **R** (All) | — | — | **R** (Only Paid OR Eligible Ready-for-Pickup) |
| **Invoices — Modify Add-on Items** | **C, D** (if Unpaid) | — | — | — | — |
| **Invoices — Collect Payment** | **U** (if Eligible) | — | — | — | **U** (if Eligible) |
| **Invoices — Release Device** | **U** (if Paid + Ready) | — | — | — | **U** (if Paid + Ready) |
| **Warranties & Claims** (`WarrantyPolicy`) | **C, R, U** (Resolve/Reopen) | **R** | **C, R** (File claims) | — | **R** |
| **Technicians — View / Create / Update** | **C, R, U** | **R** | — | — | — |
| **Reports & CSV Export** | **R** | **R** | — | — | — |
| **Users & RolePermission Matrix** (`UserPolicy`) | **C, R, U, D** (No self-delete / sole-admin delete) | — | — | — | — |
| **Audit Trail** (`AdminController::audit`) | **R** | **R** | — | — | — |
| **Backups & Restore** (`UserPolicy::manageBackups`) | **C, R, U** (Restore) | — | — | — | — |
| **Shop & SMTP Settings** (`AdminController`) | **R, U** | — | — | — | — |
| **System Notifications** (`AdminController`) | **R, U** (Mark read) | **R, U** (Mark read) | **R, U** (Mark read) | **R, U** (Mark read) | **R, U** (Mark read) |

---

## 4. Critical RBAC Observations: Current Implementation vs. Proposed Improvements

| Finding | Current Implementation | Proposed Improvement |
|---|---|---|
| **1. Hard-Coded Role Guards Shadow `RolePermission` Toggles** | Policies (`CustomerPolicy`, `PartPolicy`, `RepairTicketPolicy`, `InvoicePolicy`) and `layouts/staff.blade.php` combine `$user->hasModuleAccess(...)` with hard-coded `!$user->isCashier()`, `!$user->isTechnician()`, `$user->isInventoryStaff()`, `$user->isManager()`. Toggling `Parts inventory` ON for `Cashier` in `/users` flips `RolePermission::isAllowed()` to `true`, yet Cashier still gets `403` on `/parts` (`PartPolicy`). | Decide which modules are truly configurable vs. strictly role-locked. Lock non-configurable cells in `RolePermission::isLocked()` (and in `/users` UI) so Administrators are not misled by toggles that have no effect, OR remove redundant role exclusions where dynamic permissions are intended. |
| **2. Notifications Endpoint Lacks Module/Role Scoping** | `AdminController::notifications()` and `markAllNotificationsRead()` have no `Gate` or `hasModuleAccess()` check, and `AppServiceProvider` exposes total unread count across all notification types (including Backup & Low Inventory) to every staff role. | Filter `SystemNotification` queries by role-relevant types (e.g., `Customer message` / `Repair status update` for Technician; `Backup` / `Email delivery failed` for Admin; `Low inventory alert` for Inventory/Manager/Admin) and restrict `markAllNotificationsRead()` accordingly. |
| **3. `CustomerController::index` Exposes All Customers to Technicians** | `CustomerPolicy::viewAny()` allows Technicians to search/view every customer and all their devices/tickets (`customers.blade.php`), whereas `RepairTicketPolicy::view()` restricts Technicians strictly to their own assigned tickets. | Scope `customers.index` / `view_customer` details for Technicians if cross-technician ticket privacy is a requirement, or document that customer contact lookup is intentionally shared for walk-in deduplication. |
| **4. `TeamReportController::updateTechnician` Bypasses `UserPolicy`** | `storeTechnician()` calls `Gate::authorize('create', User::class)`, while `updateTechnician()` hardcodes `abort_unless($request->user()->isAdministrator(), 403)` instead of `Gate::authorize('update', $technician)`. | Use `Gate::authorize('update', $technician)` consistently. |
| **5. `forgot-password.blade.php` Copy Mismatch** | Tells staff to contact "Shop Administrator or Shop Manager under Users and roles", even though `Shop Manager` has `Users and roles = false` (Denied). | Update the copy to say "Shop Administrator" only, or grant Shop Manager password-reset capability if intended. |
