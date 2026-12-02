# 07. System Workflow Explanation & Architecture Summary — iRepairLink

## 1. System Overview & High-Level Architecture

**iRepairLink** is a web-based device repair shop management and monitoring system built on **Laravel 13 (PHP 8.4)**, **Blade templates**, **Alpine.js**, **Tailwind CSS 4**, and a relational **SQLite / MySQL** database. It serves walk-in repair operations from device drop-off to release, while giving customers self-service repair status tracking via a unique reference number (e.g., `RS-2042`).

### Architectural Layers (Monolithic MVC + Service Layer)

| Layer | Technologies / Components in iRepairLink | Responsibility |
| :--- | :--- | :--- |
| **Presentation Layer** | Blade Views (`resources/views/`), Alpine.js, Tailwind CSS 4, Public Customer Tracking Portal (`/track`), Staff Workspace (`/dashboard`, `/repairs`, `/invoices`, `/parts`, `/reports`) | Renders mobile-first customer tracking pages and role-tailored staff dashboards |
| **Application & Security Layer** | Laravel Controllers (`app/Http/Controllers/`), Form Request Validation, Authorization Policies (`app/Policies/`), Role Permission Matrix (`role_permissions`) | Authenticates staff, enforces role-based access control (RBAC), and validates inputs |
| **Business Logic / Domain Layer** | Services (`RepairTicketService`, `InvoicePaymentService`, `InventoryService`, `CustomerPortalService`, `EmailService`, `WarrantyService`, `ReportAnalyticsService`, `AuditService`) and Domain Events/Listeners | Coordinates atomic database transactions, status transitions, stock ledger deductions, billing rules, warranty generation, and email notifications |
| **Data Persistence Layer** | Eloquent ORM Models (`app/Models/`) backed by 33 domain tables (SQLite / MySQL) and local public/private file storage | Stores customers, devices, tickets, quotations, spare parts, invoices, warranties, and audit logs |
| **External Integration** | Configurable SMTP Mail Server (`EmailService` + Laravel Mailables) | Delivers status updates, Ready-for-Pickup alerts, payment receipts, inquiry replies, and low-stock alerts |

---

## 2. User Roles & Permissions Summary

### Core Documented Roles (Capstone Scope)

| Role | Primary Responsibilities | Key Boundaries |
| :--- | :--- | :--- |
| **Customer** | Brings defective device to shop, supplies contact/device/prior-repair details, reviews and approves/declines quotation, tracks repair via unique reference number, pays after completion, receives repaired device | No staff login; views own ticket via reference number |
| **Technician** | Registers customer and device, records previous repair history, inspects and diagnoses device, prepares repair cost quotation, performs repair, logs spare parts used, updates progress, marks device **Ready for Pickup** | Cannot process customer payments, issue receipts, or release paid devices |
| **Cashier** | Retrieves Ready-for-Pickup approved invoices, confirms total due, records payment (`Cash`, `GCash`, or `Bank transfer`), computes change, issues/emails receipt, confirms payment before releasing device with recipient signature | Cannot register/diagnose/repair devices, alter approved quotation prices, or modify parts stock |
| **Manager** | Monitors shop dashboard KPIs, repair queue, technician workload, financial/inventory reports, CSV exports, and audit logs | Monitoring access only; does not perform repair operations or repair management functions |

### Additional Roles Present in the Current Codebase

| Role | Implemented Responsibilities |
| :--- | :--- |
| **Administrator** | Full access to all 14 modules: user accounts, role permissions matrix, shop & SMTP settings, database backup/restore, and administrative overrides |
| **Inventory Staff** | Manages spare-parts catalog, barcode scanning, supplier purchases, markup pricing, stock adjustments, damaged/returned stock logging, and physical stock counts |

---

## 3. Step-by-Step Business Workflow Walkthrough

### Step 1: Customer Arrival
A walk-in customer brings a defective device (Phone, Tablet, or Laptop) to the repair shop and provides personal details (name, mobile number, email address, address) along with device details and the reported issue.

### Step 2: Device Registration
The **Technician** registers the customer (or selects an existing customer profile) and device information (type, brand/model, serial/IMEI, accessories, physical condition, reported problem) in iRepairLink. The Technician explicitly asks whether the device has a **previous repair history** and records the answer (`device_repair_histories`). The system creates a repair ticket with a unique reference number (e.g., `RS-2042`) and sets the initial status to `Received`.

### Step 3: Device Inspection and Diagnosis
The **Technician** inspects and diagnoses the device, records technical findings, customer explanation, and recommended repair steps, and moves the ticket to `Diagnosing`.

### Step 4: Repair Estimation and Customer Approval Decision
The **Technician** prepares an itemized repair quotation (`repair_quotations`: parts cost, labor cost, service fee, discount, and estimated total) and moves the ticket to `Awaiting Customer Approval`. The **Customer** reviews the diagnosis and estimated cost and makes a decision:

- **Decision = NO (Declined):**
  The customer's decline is recorded (`quotation_status = Declined`, ticket `status = Estimate Declined`). No repair charge is billed, and the unrepaired device is returned to the customer.
- **Decision = YES (Approved):**
  The customer's approval is recorded (`quotation_status = Approved`, `approved_amount` locked). Repair work is authorized to proceed, and an unpaid invoice record is synchronized in the background for later billing.

### Step 5: Device Repair
The **Technician** performs the physical repair, records progress notes and optional before/during/after condition photos, attaches any spare parts consumed from inventory (automatically deducting stock in `parts` and logging `stock_movements`), and updates the status (`In Progress`, or `On Hold` if waiting for parts). If an unexpected issue is discovered mid-repair, a revised quotation (v2+) can be submitted for customer approval before extra work is performed.

### Step 6: Repair Completion
After testing and verifying the repaired device, the **Technician** records the work performed / completion summary and updates the status to **Ready for Pickup**. The system immediately updates the Customer Tracking Portal (`/track`), makes the approved invoice eligible in the Cashier payment queue, and dispatches an email pickup notification (when SMTP email notifications are enabled).

### Step 7: Customer Pickup and Payment *(Strictly Post-Repair)*
The **Customer** returns to the shop to claim the device. The **Cashier** retrieves the repair record and approved invoice, confirms the total amount due, and collects payment via **Cash**, **GCash**, or **Bank transfer** (recording optional electronic payment reference and calculating cash change). The system validates that the ticket is `Ready for Pickup`, quotation is `Approved`, and payment covers the full total due, then marks the invoice **Paid**, updates `monthly_revenues`, and emails/prints the official receipt.

> **Enforced Business Rule:** Customers **never pay upfront** before repair completion. `InvoicePaymentService::recordPayment()` programmatically blocks payment unless `RepairTicket::isEligibleForPayment()` is true (`Ready for Pickup` + `Approved` quotation + unpaid invoice).

### Step 8: Device Release
Once payment is confirmed as **Paid**, the **Cashier** releases the repaired device to the customer and records the recipient's name and digital signature (`signature_name`, `signature_svg_path`). The system marks the ticket **Released**, logs the event to the audit trail, emails a release confirmation, and automatically generates a **Warranty** record (`warranties`, default 90 days) covering the replaced parts and labor.

---

## 4. Cross-Diagram Consistency Matrix

All six diagrams describe the exact same system, roles, and workflow rules:

| Workflow Stage | 01 Flowchart | 02 ERD Entities | 03 Activity Swimlanes | 04 Use Cases | 05 Context Flows | 06 Level 1 DFD |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **1–2. Arrival & Registration** | Steps 1–2 | `customers`, `devices`, `repair_tickets`, `device_repair_histories` | Customer → Technician → System | Register Customer & Device Intake (`<<include>>` Previous Repair History) | Personal/device info ↔ Unique Ref # | Process `1.0` → `D1`, `D2`, `D6` |
| **3. Inspection & Diagnosis** | Step 3 | `repair_tickets`, `repair_ticket_logs` | Technician → System | Inspect & Diagnose Device | Diagnosis & findings | Process `2.0` ↔ `D1`, `D2` |
| **4. Estimation & Decision** | Step 4 + YES/NO Diamond | `repair_quotations`, `repair_tickets`, `invoices` | Technician → System → Customer (`[Yes]`/`[No]`) | Prepare Quotation, Review & Decide, Record Decision | Quotation ↔ Approval/Decline | Process `3.0` ↔ `D2`, `D3`, `D4`, `D5` |
| **5–6. Repair & Completion** | Steps 5–6 | `repair_tickets`, `repair_ticket_parts`, `parts`, `stock_movements`, `system_notifications` | Technician → System → Customer | Perform Repair (`<<extend>>` Parts/Photos), Mark Ready for Pickup, Track Status | Repair updates, parts used, pickup alerts | Process `4.0` ↔ `D2`, `D3`, `D4`, `D5`, `D6` → SMTP |
| **7–8. Payment & Release** | Steps 7–8 + Paid Check | `invoices`, `invoice_items`, `monthly_revenues`, `warranties` | Customer → Cashier → System | View Invoices, Record Payment (`<<include>>` Receipt), Release Device (`<<include>>` Signature) | Payment info ↔ Receipt & release confirmation | Process `5.0` ↔ `D2`, `D5`, `D6` → SMTP |
| **Shop Monitoring** | *(Oversight outside ticket flow)* | `audit_logs`, `monthly_revenues`, `parts`, `repair_tickets` | *(Monitoring role outside transaction flow)* | Monitor Dashboard, Repair Queue, Reports (`<<extend>>` CSV), Audit Trail | Filter requests ↔ Reports & Alerts | Process `6.0` (read-only) ← `D1`–`D6` → Manager |

---

## 5. Differences Between Documented Business Workflow & Current Implementation

Per strict architectural honesty, the diagrams in `01`–`06` follow the approved **documented business workflow**, while the table below explicitly records every difference observed in the current Laravel codebase (`app/` and `database/migrations/`):

| # | Area | Documented Business Workflow | Current Codebase Implementation | Recommendation / Academic Note |
| :-: | :--- | :--- | :--- | :--- |
| 1 | **Manager Permissions & Technician Assignment** | Manager has **monitoring access only** and does not perform repair management functions. Technician registers, diagnoses, obtains approval, and directly repairs the device. | In `app/Policies/RepairTicketPolicy.php` and `RepairTicketService.php`, after customer approval the ticket enters `Awaiting Technician Assignment` (`technician_id = null`). A **Shop Manager** (or Administrator) must assign a Technician via `/assignments` (`repair_assignments`) before repair work can start. `Shop Manager` can also `cancel` tickets, `recordCustomerDecision`, and reply to customer inquiries. | Clarify with your adviser whether Technician Assignment stays with Manager or should be restricted so Manager is strictly read-only in code to match the manuscript. |
| 2 | **Additional System Roles** | Four core roles: Customer, Technician, Cashier, Manager. | `User::ROLES` also defines **Administrator** (full access, users/roles, settings, backups) and **Inventory Staff** (parts catalog, barcode scanning, suppliers, stock counts). | Mention `Administrator` and `Inventory Staff` as supporting system administration/inventory roles in your Scope & Delimitation section. |
| 3 | **Online Quotation Approval & Pre-Visit Inquiries** | Walk-in customers review estimates at the shop and track repairs via reference number. | Customers can also approve/decline quotations online directly from `/track` (`CustomerPortalController::decideQuotation`), message staff, submit 1–5 star ratings, and submit pre-visit online inquiries (`/track/inquiries` with OTP verification) that staff convert into repair tickets. | Highlight these as value-added web portal features extending the walk-in workflow. |
| 4 | **Declined Repair Return Handover** | When the customer declines the estimate, record the decision and follow a return process for the unrepaired device. | Declining the initial quotation sets `status = 'Estimate Declined'` (immediately closing the ticket with `isClosed() = true`) and logs *"Device ready for return without repair charge."* There is currently **no separate `Returned Unrepaired` status or handover signature step** to confirm physical return of declined devices. | Identify this as a minor gap / future enhancement (adding a physical return confirmation timestamp/signature for declined devices). |
| 5 | **Unpaid Invoice Creation Timing** | Cashier handles payment after repair completion. | Payment collection is strictly enforced **only after `Ready for Pickup`** (`isEligibleForPayment()`), matching the business rule. Internally, however, an unpaid `invoices` record is first created upon quotation approval and re-synced at `Ready for Pickup` before becoming visible in the Cashier's queue. | Fully compliant with the post-repair payment rule; internal invoice pre-sync simply locks in the approved quotation pricing. |
| 6 | **Email Notification Dependency** | Customer receives pickup notification if implemented. | Implemented via `EmailService` and Laravel Mail (`RepairStatusUpdatedMail`, `PaymentReceiptMail`), but real delivery depends on configuring SMTP credentials in **Shop Settings** (defaults to `log` driver in local development). SMS notifications are not implemented. | State in Technical Limitations that customer notifications use Email (SMTP) rather than SMS. |

---

## 6. How to Export These Diagrams for Microsoft Word

1. **Mermaid Diagrams (`01`, `02`, `05`, `06`):**
   - Open [https://mermaid.live](https://mermaid.live/)
   - Paste the contents inside the ```` ```mermaid ```` block.
   - Click **Actions → Export PNG** (2x or 3x scale for sharp print quality) or **Export SVG**, then insert into Microsoft Word (*Insert → Pictures*).
   - Alternatively, open **Draw.io** (`app.diagrams.net`), choose **Arrange → Insert → Advanced → Mermaid**, and edit shapes/spacing visually.
2. **PlantUML Diagrams (`03`, `04`):**
   - Open [https://www.plantuml.com/plantuml/uml/](https://www.plantuml.com/plantuml/uml/)
   - Paste the contents inside the ```` ```plantuml ```` block (from `@startuml` to `@enduml`).
   - Download the **PNG** or **SVG** output and insert it into your capstone document.
