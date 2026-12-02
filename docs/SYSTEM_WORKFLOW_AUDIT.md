# iRepairLink — System & Business Workflow Audit

**Audit Date:** November 24, 2026  
**Scope:** End-to-end verification of the 15-step walk-in repair shop business workflow, role permissions, database relationships, state transitions, notifications, and data integrity.

---

## 1. Real-World Business Workflow Mapping

The repair shop operates strictly as a **walk-in, pay-on-pickup** service center with these mandatory rules:
1. Customer walks into the shop and hands over their device.
2. System records customer details and device details (preventing duplicate customers).
3. Technician receives the assigned repair request.
4. Technician inspects the device and asks the customer whether the device has a **previous repair history**.
5. Technician diagnoses the problem (separate from customer-reported complaint).
6. Technician prepares an **estimated repair cost (quotation)**.
7. Customer is informed of the diagnosis and estimated cost.
8. Customer decides whether to **approve or reject** the quotation.
9. If approved, technician proceeds with the repair; **a rejected quotation must NOT proceed to repair**.
10. Technician updates repair status as work progresses (`In Progress`, `Waiting for parts`, `Testing`, `Ready for pickup`).
11. Customer receives status notifications and can track progress via the Customer Portal (`/track`).
12. Once ready, customer returns to the shop.
13. Cashier collects counter payment (`Cash`, `GCash`, or `Bank transfer` — **no online payment gateway, no pre-repair payment**).
14. Cashier releases the device to the customer (`Released`) and warranty begins automatically.

---

## 2. Role Architecture & Access Matrix

| Role | Primary Responsibilities | Key Routes / Pages | Enforcement |
|---|---|---|---|
| **Administrator** | Full shop oversight, technician assignment/reassignment, user & role permission management, backups, settings, audit logs, and full fallback operational control. | All routes | `User::isAdministrator()`, Policies |
| **Shop Manager** | Read-only operational & financial monitoring across dashboards, repairs, customers, devices, parts, suppliers, transactions, technicians, reports, and audit logs. | `/dashboard`, `/repairs`, `/devices`, `/customers`, `/parts`, `/suppliers`, `/invoices`, `/warranty`, `/technicians`, `/reports`, `/audit` | Policies return `false` for `create`/`update`/`delete` |
| **Technician** | Register walk-in repairs (auto-assigned to self), record previous repair history, perform inspection & diagnosis, prepare initial/revised quotations, record customer approval/decline, attach used parts, upload photos, update repair progress up to `Ready for pickup`, reply to customer messages, file warranty claims. | `/dashboard`, `/repairs/create`, `/repairs`, `/repairs/{ticket}`, `/devices`, `/customers`, `/parts` (read-only), `/warranty`, `/notifications` | `RepairTicketPolicy::view` restricts to `technician_id === $user->id` |
| **Inventory Staff** | Manage parts catalog, barcode/QR scanning (`lookup`, `in`, `out`), stock adjustments, reorder requests, supplier records & purchases. | `/dashboard`, `/parts`, `/suppliers`, `/notifications` | Blocked from repairs, customers, invoices, admin |
| **Cashier** | View Ready-for-Pickup approved payment queue, collect counter payments (`Cash`, `GCash`, `Bank transfer`), print/email official receipts, complete device release (`Released`), view warranty records. | `/dashboard`, `/invoices`, `/invoices/{invoice}`, `/warranty` (read-only), `/notifications` | Blocked from repairs, parts, customers, admin; `InvoicePolicy::view` restricts unpaid invoices to `isEligibleForPayment()` |
| **Customer (Public)** | Track repair status, view diagnosis explanation, quotation summary, bench photos, and exchange messages using Ticket Reference + last 4 digits of mobile. | `/track`, `POST /track/messages` | Verified via `ticket_number` + `mobile_last4` |

---

## 3. Critical Workflow & System Disconnects Discovered

### WF-01: Critical Data-Integrity Bug in Walk-In Intake Validation (`RepairTicketController::store`)
- **Current Problem:** In `app/Http/Controllers/RepairTicketController.php` (lines 205–207), `customer_mode` defaults to `'existing'` in Alpine (`intakeBuilder`), and validation specifies:
  - `'customer_id' => ['nullable', 'integer', 'exists:customers,id']`
  - `'name' => ['required_if:customer_mode,new', 'nullable', 'string', 'max:255']`
  If a user leaves `customer_mode` on `'existing'` without clicking a customer chip, Laravel validation **passes** with `customer_id = null` and `name = null`. Then `RepairTicketService::registerIntake` (lines 72–108) falls through to the `new` customer branch and creates a `Customer` record with `name = ''` (empty string)!
- **Affected Roles:** Technician, Administrator, Customer.
- **Recommended Solution:** Enforce `'customer_id' => ['required_if:customer_mode,existing', 'nullable', 'integer', 'exists:customers,id']` with a clear validation message (`"Select an existing customer or switch to Register new customer."`), plus client-side guard in `intake.blade.php`.
- **Files:** `app/Http/Controllers/RepairTicketController.php`, `resources/views/staff/intake.blade.php`.
- **Priority:** **Critical**

### WF-02: Intake Form Prematurely Blurs Walk-In Registration with Quotation Approval & Payment/Invoice Creation
- **Current Problem:** `resources/views/staff/intake.blade.php` includes `agreed_estimate` and a checkbox `"Customer already approved the initial estimate (if entered)"` at registration time. When checked, `RepairTicketService::registerIntake` immediately skips `Pending Diagnosis`, sets status to `In Progress`, marks `quotation_status = Approved`, and creates an `Invoice` *before* any technician inspection or diagnosis occurs. Meanwhile, `quickStore()` exists in `RepairTicketController` as a hidden/unused route (`POST /repairs/quick`) that hardcodes dummy mobile `'09170001234'`.
- **Why It Is a Problem:** In the real shop workflow, the technician must first inspect the device, check previous repair history, diagnose the issue, and prepare a quotation before approval. Allowing an untested intake checkbox to skip diagnosis & auto-create an invoice confuses staff and violates the sequence. Also, `quickStore()` creates dummy phone numbers that break customer portal verification.
- **Affected Roles:** Technician, Administrator, Cashier, Customer.
- **Recommended Solution:** Keep `registerIntake` backend support intact where needed for tests, but in `intake.blade.php` UI clarify/streamline intake around **Customer + Device + Problem + Previous Repair History** (Steps 1–5) while keeping optional initial estimate clearly marked as "Optional walk-in estimate (only if pre-quoted)" in a collapsible/secondary section rather than the default path, so new walk-ins naturally enter `Pending Diagnosis` -> `Diagnosing` -> `Quotation` -> `Approval`.
- **Files:** `resources/views/staff/intake.blade.php`, `app/Services/RepairTicketService.php`.
- **Priority:** **High**

### WF-03: Status Dropdown Allows Jumping to `Awaiting Approval` Without a Quotation (and Duplicated Quotation Inputs)
- **Current Problem:** On `repairs/show.blade.php`:
  1. The status dropdown (`TECHNICIAN_ALLOWED_STATUSES`) includes `Awaiting Approval` and `Declined / Closed` manually. A technician can move a ticket to `Awaiting Approval` *without* creating a `RepairQuotation` record, leaving `latestQuotation === null` and `estimated_total = 0`.
  2. Technicians must type diagnosis findings in the **Technical inspection & diagnosis** form (`findings`, `recommended_repair`) and then re-enter `identified_problem` and `recommended_repair` again in the **Prepare initial repair estimate** form.
  3. The quotation form does not show a real-time calculated total (`parts + labor + service_fee - discount`) before submission.
- **Affected Roles:** Technician, Administrator.
- **Recommended Solution:**
  - Pre-fill `identified_problem` and `recommended_repair` seamlessly and show live estimated total calculation in Alpine.js (`parts_cost + labor_cost + service_fee - discount`).
  - Prevent manual transition to `Awaiting Approval` unless at least one `Pending` quotation exists (or guide the user directly to the Quotation builder), and disable manual `Declined / Closed` unless a quotation was declined or show clear guidance.
  - Display a single, clear **Next Workflow Action** banner at the top of `repairs/show.blade.php` showing exactly where the ticket is in the 15-step workflow (e.g., *"1. Complete Technical Diagnosis" -> "2. Prepare Quotation v1" -> "3. Record Customer Approval" -> "4. Repair & Attach Parts" -> "5. Mark Ready for Pickup"*).
- **Files:** `app/Services/RepairTicketService.php`, `resources/views/repairs/show.blade.php`.
- **Priority:** **High**

### WF-04: `Declined / Closed` Tickets Counted as "Open Repairs" in Technicians Module & Unassigned Tickets Have No Actionable Assignment UI
- **Current Problem:**
  1. `TeamReportController::technicians()` (line 46) queries `->whereNotIn('status', ['Completed', 'Released'])` — omitting `'Declined / Closed'`! `staff/technicians.blade.php` (lines 74, 157, 176) repeats the same bug. Declined/closed repairs inflate technician active workload counts and show up under `Assigned jobs`.
  2. `TeamReportController::technicians()` computes `$unassignedCount` and displays it in a KPI tile (`"Unassigned tickets"`), yet there is **no way to view or assign those unassigned tickets** from the Technicians page or Repairs page without opening each ticket individually!
- **Affected Roles:** Administrator, Shop Manager, Technician.
- **Recommended Solution:**
  - Exclude `'Declined / Closed'` from active/open repair counts in `TeamReportController::technicians()` and `staff/technicians.blade.php` (and add a `'Declined'` or `'Closed'` column/filter).
  - Add an `"Unassigned"` filter pill on `staff/repairs.blade.php` (and a link from the `"Unassigned tickets"` KPI card on `staff/technicians.blade.php`) plus an inline quick-assign technician control for Administrators on `repairs/show.blade.php` and `repairs.blade.php` so unassigned walk-ins never fall through the cracks.
- **Files:** `app/Http/Controllers/TeamReportController.php`, `app/Http/Controllers/RepairTicketController.php`, `resources/views/staff/technicians.blade.php`, `resources/views/staff/repairs.blade.php`.
- **Priority:** **High**

### WF-05: Global Unread Notifications Not Scoped by Role and Not Actionable
- **Current Problem:**
  - `AppServiceProvider.php` counts *all* unread rows in `system_notifications` regardless of role (`Cashier`, `Technician`, `Inventory Staff`, `Administrator`).
  - `AdminController::notifications()` returns *all* notifications to *all* roles: a Cashier sees `"Low inventory alert"`, Inventory Staff see `"Ready-for-pickup alert"`, and Technician A sees updates for Technician B's tickets!
  - Clicking `"Mark all as read"` marks every notification read globally across all staff accounts.
  - Notification rows in `staff/notifications.blade.php` show plain text with **no link** to the referenced `repair_ticket_id` or `parts.index`!
- **Affected Roles:** Administrator, Shop Manager, Technician, Cashier, Inventory Staff.
- **Recommended Solution:**
  - Filter notifications in both `AppServiceProvider` (topbar/sidebar badge) and `AdminController::notifications()` by the logged-in user's role/permissions:
    - **Cashier:** Ready-for-pickup alerts & payment-related notifications.
    - **Technician:** Notifications for repair tickets assigned to `$user->id` (and low-stock alerts only if they have parts access, or ticket-scoped alerts).
    - **Inventory Staff:** Low inventory alerts only.
    - **Admin / Shop Manager:** All shop notifications.
  - Make each notification row link directly to its `RepairTicket` (or `Invoice` for Cashier, or `Parts` for Inventory Staff).
- **Files:** `app/Providers/AppServiceProvider.php`, `app/Http/Controllers/AdminController.php`, `resources/views/staff/notifications.blade.php`.
- **Priority:** **High**

### WF-06: Cashier Queue Counter & Tab Mismatch (`InvoiceController::index`)
- **Current Problem:**
  - In `InvoiceController::index`, the `queue` tab displays `$awaitingPayment->concat($awaitingRelease)`, which includes both unpaid ready-for-pickup invoices and paid-awaiting-release invoices. However, the tab label says `"Payment queue ({{ $awaitingPaymentCount }})"` — displaying `0` even when paid devices are waiting for Cashier release!
  - Furthermore, `History` and `Receipts` tabs display identical data (`$paidInvoices`).
- **Affected Roles:** Cashier, Administrator, Shop Manager.
- **Recommended Solution:**
  - Show `"Action Queue ({{ $awaitingPaymentCount + $awaitingReleaseCount }})"` (or separate `"Ready for Payment ({{ $awaitingPaymentCount }})"` and `"Paid · Awaiting Release ({{ $awaitingReleaseCount }})"` clearly), and consolidate `Payment History` and `Receipts` into `"Payment History & Receipts"` while keeping `?tab=receipts` route backwards-compatible.
- **Files:** `app/Http/Controllers/InvoiceController.php`, `resources/views/staff/invoices.blade.php`, `resources/views/layouts/staff.blade.php`.
- **Priority:** **Medium**

### WF-07: Legacy Status Names in `DemoDataSeeder` vs. Standardized Workflow Statuses
- **Current Problem:** `DemoDataSeeder` creates tickets using `'Under repair'` and `'Completed'`, while `RepairTicket::FLOW` and `RepairTicket::TECHNICIAN_ALLOWED_STATUSES` use `'In Progress'` and `'Ready for pickup'`. Although `GROUP_MAP` maps both, seeing `'Under repair'` on some demo tickets and `'In Progress'` on new tickets creates inconsistent terminology for staff.
- **Affected Roles:** All Staff, Customer.
- **Recommended Solution:** Keep `GROUP_MAP` compatibility for any legacy DB rows, and ensure all UI badges/actions consistently display normalized workflow status labels and align `DemoDataSeeder` or UI helpers cleanly without breaking existing tests.
- **Files:** `app/Models/RepairTicket.php`, `database/seeders/DemoDataSeeder.php`.
- **Priority:** **Low**
