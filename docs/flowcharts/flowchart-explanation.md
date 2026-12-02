# System Flowcharts Documentation

**Project:** iRepair Gadget Service Center — Repair Shop Management System  
**Document Purpose:** Technical System Analysis, Academic Research Documentation, and Oral Defense Presentation

---

## 1. Flowcharting Standards and Notation

All seven flowcharts in this directory are constructed directly from the implemented Laravel 12 source code, database schema, authorization policies, and service classes. No unimplemented or hypothetical features are included.

Each diagram adheres to standard ISO 5807 academic flowcharting conventions using a high-contrast, black-and-white layout optimized for A4 printing:

| Flowchart Symbol | Mermaid Syntax | Meaning and Usage |
| :--- | :--- | :--- |
| **Oval (Terminator)** | `(["Start"])` / `(["End"])` | Marks the logical entry and exit points of a workflow. |
| **Rectangle (Process)** | `["Process"]` | Represents an internal system operation, calculation, status update, or database transaction. |
| **Diamond (Decision)** | `{"Condition?"}` | Represents a conditional evaluation with explicit **Yes** and **No** branches. |
| **Parallelogram (Input / Output)** | `[/"Input or Output"/]` | Represents user data entry, form submission, displayed screens, printed slips/receipts, or dispatched emails. |
| **Solid Arrow** | `-->` | Indicates sequential direction of process execution. |
| **Dashed Arrow** | `-.->` | Indicates inter-module data synchronization (used in Figure 1). |

---

## 2. Implemented User Roles and Module Permissions

Access to the authenticated staff workspace is governed by `User::hasModuleAccess()`, Laravel authorization policies (`RepairTicketPolicy`, `InvoicePolicy`, `CustomerPolicy`, `PartPolicy`, `UserPolicy`, `WarrantyPolicy`), and the configurable `RolePermission` matrix (`role_permissions` table). In addition, customers interact with the system without login credentials through the public Customer Tracking Portal (`/track`).

The default module access configuration implemented in `App\Models\RolePermission::DEFAULT_MATRIX` is summarized below:

| System Module | Administrator | Shop Manager | Technician | Inventory Staff | Cashier |
| :--- | :---: | :---: | :---: | :---: | :---: |
| Dashboard (and QR/Code Scanner) | Allowed | Allowed | Allowed | Allowed | Allowed |
| Customers | Allowed | Allowed | Allowed | Denied | Allowed |
| Repairs and Devices | Allowed | Allowed | Allowed | Denied | Allowed |
| Parts Inventory | Allowed | Allowed | Allowed | Allowed | Denied |
| Suppliers | Allowed | Allowed | Denied | Allowed | Denied |
| Job Orders and Invoices | Allowed | Allowed | View Only* | Denied | Allowed |
| Warranty | Allowed | Allowed | Allowed | Denied | Allowed |
| Technicians | Allowed | Allowed | Denied | Denied | Denied |
| Reports (and CSV Export) | Allowed | Allowed | Denied | Denied | Denied |
| Users and Roles | Allowed | Denied | Denied | Denied | Denied |
| Audit Trail | Allowed | Allowed | Denied | Denied | Denied |
| Backup and Restore | Allowed | Denied | Denied | Denied | Denied |
| Settings | Allowed | Denied | Denied | Denied | Denied |

*\*Note: Under `InvoicePolicy`, staff with access to the **Repairs** module may view an invoice associated with a repair ticket, whereas recording payments, adding retail items, and applying customer discounts require **Job Orders and Invoices** access (or the Shop Manager / Administrator role). All authenticated staff can access **Notifications**.*

---

## 3. Explanation of Each Flowchart

### Figure 1: Overall System Flowchart (`overall-system-flowchart.mmd`)

The Overall System Flowchart illustrates how external customers and internal staff enter, authenticate, and interact with the Repair Shop Management System, as well as how data flows across its core modules and background services.

1. **System Entry and Routing:** Upon accessing the web application, users either open the public **Customer Tracking Portal** (`/track`) or enter the **Staff Workspace** (`/login`).
2. **Public Customer Portal Path:** Customers do not maintain user accounts. Instead, they enter their repair reference number (e.g., `RS-2042`) and the last four digits of their registered mobile number (`mobile_last4`). If verified, the system displays repair progress, diagnostic findings, repair quotation, stage photographs with lightbox view, and two-way messages. Customers may submit messages or image attachments, which generate unread portal notifications for staff.
3. **Staff Authentication:** Staff members sign in with their email address and password. If a user selects *Forgot Password*, the system displays a security notice instructing them to contact the Administrator or Shop Manager, as staff passwords are managed internally. During login, the system verifies both credential validity and active account status (`is_active = true`), regenerates the session, and records a sign-in entry in the **Audit Trail**.
4. **Role-Based Access Control:** After loading the **Dashboard**, available functions depend on the authenticated user's role (`Administrator`, `Shop Manager`, `Technician`, `Cashier`, or `Inventory Staff`). Every module request is checked against the `RolePermission` matrix and model policies; unauthorized requests are hidden in navigation or rejected with HTTP `403`.
5. **Module Connectivity, Services, and Logging:** Operations in **Customers, Devices, and Repairs** synchronize with **Parts Inventory and Suppliers** (stock deductions, returns, and low-stock alerts) and **Job Orders, Invoices, and Warranty** (itemized counter billing, on-demand receipt re-emailing, and post-release warranty generation). Background services manage automated off-site database backups (`routes/console.php` daily scheduler via `backup:offsite`) and dynamic transactional SMTP mail delivery (`EmailService`). Every transaction updates the relational database, updates **Monthly Revenue** where applicable, logs activity in the **Audit Trail**, and dispatches notifications until the user signs out.

---

### Figure 2: Device Repair Process Flowchart (`device-repair-process.mmd`)

The Device Repair Process Flowchart documents the complete end-to-end lifecycle of a repair job across three operational phases, from counter intake to device handover.

1. **Phase 1 — Customer Registration and Repair Intake:** When a customer brings one or more devices to the shop counter, staff check whether the customer already has a record. New customers are registered with their name, mobile number (from which the last four digits are extracted for portal verification), email, and address; existing customer profiles can be selected or opened directly via one-click prefilled intake (`/repairs/create?customer_id=...`). Staff enter each device's type (`Phone`, `Tablet`, `Laptop`, or `Other`), brand and model, serial/IMEI, accessories, reported problem, optional agreed estimate, and optional drop-off photograph. If an estimate amount is entered, the system enforces confirmation that the customer agreed to the estimate (`estimate_agreed`). Upon submission, the system creates the `Device` record, a `RepairTicket` in `'Received'` status (`RS-XXXX`), and a synchronized `'Unpaid'` `Invoice` (`INV-XXXX`), then outputs a printable customer slip with the portal QR code and a device bench tag. If a technician was not selected during intake, one is assigned from the ticket details view.
2. **Phase 2 — Diagnosis, Parts Allocation, and Repair:** The assigned technician updates the ticket status to `'Diagnosing'`, completes the pre-repair inspection checklist (`powers_on`, `accessories_received`, `sim_sd_removed`, `backup_offered`), and records diagnostic findings (assisted by keyword fault suggestions), a plain-language customer explanation, recommended repair actions, labor cost, and service fee. Saving these details automatically recalculates the linked invoice quotation and portal telemetry. If replacement parts are needed, the system checks `Part` stock availability. When stock is insufficient, the ticket is placed in `'Waiting for parts'` until inventory is restocked. When stock is available, attaching the part deducts inventory, logs a `'used'` stock movement, updates the invoice, and triggers a low inventory alert, sending an email alert via `EmailService` if configured. The technician then sets the ticket to `'Under repair'`, uploads stage photographs (`before_front`, `before_back`, `during`, `after`) and timeline notes, uses the one-click Resend Email action to update the customer if requested, and advances the device to `'Testing'`. If testing fails, the ticket returns to `'Under repair'`; once testing passes, the status is updated to `'Ready for pickup'`, generating a pickup notification and sending an automated email alert if customer notification is enabled and a valid email address is on file.
3. **Phase 3 — Counter Payment and Device Release:** Payment is collected strictly at the shop counter after the device has been repaired and marked `'Ready for pickup'`. When the customer arrives, the cashier opens the synchronized invoice, optionally adds custom retail items or a discount, and records payment via `Cash`, `GCash`, or `Bank transfer`. The system computes change due, marks the invoice `'Paid'`, increments `MonthlyRevenue`, sends an email payment receipt (which can also be resent on-demand anytime via `/invoices/{invoice}/email-receipt`), and prints the official receipt. Staff then mark the ticket `'Completed'` and capture the customer's release signature (typed full name or drawn digital signature). The system blocks transitions to `'Released'` if no signature is provided. Once signed, the ticket is marked `'Released'` with a `released_at` timestamp, the system automatically creates a `Warranty` record based on configured shop warranty days, and the device and warranty slip are released to the customer.

---

### Figure 3: Administrator Flowchart (`admin-flowchart.mmd`)

The Administrator Flowchart details the workflows available to the `Administrator` role, which holds unrestricted access to all administrative, analytical, and operational modules.

1. **Authentication and Dashboard:** After credential and active-account verification, the Administrator views shop-wide metrics on the Dashboard, including bench status counts, low-stock parts, recent staff activity, and year-to-date income.
2. **Users and Roles Management:** Under `/users`, the Administrator creates active staff accounts with full contact and specialty details, updates existing users (roles, specialties, active status, passwords), deletes accounts safely (unassigning active repair ticket allocations and preventing self-deletion or deletion of the sole active Administrator), and dynamically toggles module permissions in the `RolePermission` matrix, including the restricted `Settings` module.
3. **Technicians and Reports:** The Administrator manages technician profiles, specialties, and workloads under `/technicians`, and reviews seven analytical report views (`Repairs`, `Technician performance`, `Inventory`, `Best-selling parts`, `Income`, `Customers`, and `Analytics`) across selectable periods (`ytd`, `6m`, `3m`) with one-click streamed CSV export.
4. **Audit Trail and Notifications:** The Administrator reviews chronological logs across four audit categories (`User activity`, `Inventory changes`, `Repair history`, and `Login history`) and monitors or clears unread system notifications.
5. **Database Backup, Disaster Recovery, and Dynamic SMTP Settings:**
   - Under `/backups`, the Administrator creates on-demand database snapshots (`Local`, `Email`, `Amazon S3`, or `Both`), configures automated daily off-site schedules (daily execution time, channel, recipient email, retention days with automated cleanup of expired files), downloads snapshot files (`.sqlite` / `.sql`), and restores historical snapshots with PDO reconnection.
   - Under `/settings`, the Administrator configures shop identity, default warranty duration (`warranty_days`), default inventory reorder thresholds (`default_reorder_level`), and dynamic SMTP mail delivery credentials (`mail_mailer`, `mail_host`, `mail_port`, `mail_encryption`, `mail_from_address`, `mail_from_name`, `mail_username`, `mail_password`), verified via live test email execution (`/settings/test-email` and `php artisan mail:test`).

---

### Figure 4: Cashier Flowchart (`cashier-flowchart.mmd`)

The Cashier Flowchart depicts counter operations performed by users assigned the `Cashier` role.

1. **Counter Intake and Customer Records:** After signing in, the Cashier registers new customers or updates existing profiles (with one-click prefilled intake available from `/customers`) and creates single- or multi-device repair tickets at drop-off. Validated tickets generate reference numbers (`RS-XXXX`), printable QR tracking slips, and unpaid invoices routed to the repair bench.
2. **Billing and Counter Payment Collection:** When repairs reach `'Ready for pickup'`, the Cashier opens `Job Orders and Invoices`, synchronizes parts, labor, and service fees from the ticket, manages custom add-ons or discounts, and records counter payments (`Cash`, `GCash`, or `Bank transfer`). Recording payment calculates customer change, updates `MonthlyRevenue`, emails a receipt (with on-demand receipt re-emailing available via `/invoices/{invoice}/email-receipt`), and prints an official counter receipt.
3. **Customer Communication and Device Release:** The Cashier replies to customer portal inquiries, triggers status email re-dispatch via the ticket drawer (`/repairs/{repairTicket}/resend-email`), marks paid repairs `'Completed'`, collects the mandatory customer release signature, and updates the ticket to `'Released'`, which automatically activates post-repair warranty coverage.
4. **Post-Release Warranty Handling:** When a customer returns with a covered repair issue, the Cashier checks warranty validity, files an `'Open'` warranty claim (`WC-XXX`) if the warranty has not expired, or updates resolved claims.

---

### Figure 5: Technician Flowchart (`technician-flowchart.mmd`)

The Technician Flowchart outlines bench repair, diagnostic, inventory, and warranty tasks performed by the `Technician` role.

1. **Bench Queue and Diagnostics:** After signing in, the Technician views open bench jobs sorted by due date or scans a device tag (`RS-XXXX`). Moving a ticket to `'Diagnosing'`, the Technician completes the pre-repair inspection checklist (`powers_on`, `accessories_received`, `sim_sd_removed`, `backup_offered`), records diagnostic findings (assisted by keyword-based fault suggestions), customer explanations, and labor or service charges, which synchronize directly with the ticket invoice and Customer Portal quotation.
2. **Parts Allocation and Repair Execution:** If replacement parts are needed, the Technician attaches parts from inventory (or places the ticket in `'Waiting for parts'` and requests a reorder when out of stock). Attaching parts deducts stock and triggers low-inventory notifications and email alerts when quantities reach the reorder level. During `'Under repair'`, the Technician documents before, during, and after photographs, records timeline notes, replies to customer messages, resends status emails on demand, and conducts `'Testing'`. Once testing passes, the Technician marks the ticket `'Ready for pickup'`, notifying both the customer (via automated email) and the Cashier counter.
3. **Inventory and Warranty Support:** Through **Parts Inventory**, Technicians add or edit part records, scan QR codes to stock items in or out, and print shelf QR labels. Through **Warranty**, Technicians inspect warranty claims and toggle claim statuses between `'Open'` and `'Resolved'`. Recording customer payments remains restricted to Cashier, Shop Manager, and Administrator roles.

---

### Figure 6: Customer Flowchart (`customer-flowchart.mmd`)

The Customer Flowchart presents the system from the customer's perspective across physical counter interactions and the mobile-first public tracking portal.

1. **Device Drop-Off:** The customer brings the faulty device to the counter, provides contact information and problem details, and confirms any upfront repair estimate if quoted (or proceeds with diagnostic intake without a fixed upfront estimate). The customer receives a repair slip bearing the ticket reference number (`RS-XXXX`), the last four digits of their registered mobile number (`mobile_last4`), and a QR code linking to `/track`.
2. **Online Repair Tracking and Messaging:** By scanning the QR code or visiting `/track`, the customer enters the reference number and the last four digits of their mobile number. Upon verification, the customer views live step progress (`10%` to `100%`), plain-language findings, the current repair quotation, before/during/after device photographs with lightbox viewer, and the message thread. Customers may send text messages (or quick-message templates) and optional photo attachments to shop staff, and receive email notifications upon staff replies and milestone updates.
3. **Pickup, Counter Payment, and Signature:** Once the repair reaches `'Ready for pickup'`, the customer receives an email alert (if an email address was provided) and sees the updated portal status. At the shop counter, the customer reviews the itemized invoice, pays the balance via `Cash`, `GCash`, or `Bank transfer`, receives an official receipt (and digital email receipt), and signs the release form to claim the device along with active warranty coverage.
4. **Warranty Claim:** If a covered fault recurs after release, the customer returns the device to the counter. Provided the warranty has not expired, staff file a warranty claim (`WC-XXX`) for service resolution.

---

### Figure 7: Shop Manager Flowchart (`shop-manager-flowchart.mmd`)

The Shop Manager Flowchart details supervisory and operational responsibilities performed by the `Shop Manager` role.

1. **Authentication and Operations Dashboard:** The Shop Manager authenticates at `/login` and accesses the operational dashboard to oversee shop-wide bench throughput, active repair tickets categorized by due date, devices ready for pickup, low-stock parts, and financial performance.
2. **Technician Team Management:** Under `/technicians`, the Shop Manager monitors technician workloads, assigns or reallocates repair tickets, and creates or updates technician user accounts and specialty assignments.
3. **Business Reports and CSV Analytics:** Accesses business intelligence across seven analytical tabs (`Repairs`, `Technicians`, `Inventory`, `Best-selling parts`, `Income`, `Customers`, and `Analytics`) over selectable periods (`ytd`, `6m`, `3m`), and exports datasets via streamed CSV download.
4. **Operational Oversight & Counter Billing:** Executes customer registrations and repair intakes (including prefilled intake via `customer_id`), uploads stage photographs, manages invoices, applies authorized discounts, records counter payments (`Cash`, `GCash`, `Bank transfer`), prints official receipts, and resends payment receipt or status update emails on demand.
5. **Inventory, Suppliers, and Audit Verification:** Manages inventory stock levels, logs supplier purchases, monitors low-stock alerts, reviews warranty claims (`WC-XXX`), and audits staff activity across the four categories of the **Audit Trail**.
6. **Segregation of Duties:** Administrative system modules (`Users and Roles`, `Backup and Restore`, and `Settings`) remain restricted to the `Administrator` role by default under `RolePermission::DEFAULT_MATRIX` and authorization policies.

---

## 4. Exporting Flowcharts as High-Resolution Images for Academic Papers

Any `.mmd` file in `docs/flowcharts/` can be exported to print-ready **PNG** (300+ DPI) or lossless **SVG / PDF** format for Microsoft Word, Google Docs, LaTeX, or presentation slides using one of the following methods:

### Method A: Mermaid CLI (`mmdc`) — Recommended for Print Quality
If Node.js is available on your machine, run the official Mermaid CLI via `npx` from the project root to export crisp, high-resolution images with a white background:

```bash
# Export all flowcharts as high-resolution PNG images (scale 3 = print-grade A4 clarity)
for file in docs/flowcharts/*.mmd; do
  npx -y @mermaid-js/mermaid-cli -i "$file" -o "${file%.mmd}.png" -b white -s 3
done

# Or export as scalable vector graphics (SVG) for lossless zooming in PDFs/slides
for file in docs/flowcharts/*.mmd; do
  npx -y @mermaid-js/mermaid-cli -i "$file" -o "${file%.mmd}.svg" -b white
done
```

### Method B: Mermaid Live Editor (No Installation Required)
1. Open [https://mermaid.live](https://mermaid.live) in a web browser.
2. Open any `.mmd` file from `docs/flowcharts/`, copy its entire contents, and paste it into the **Code** panel on the left.
3. Open **Actions** in the lower-left panel and choose **PNG** (set a high width/scale for Word or Google Docs) or **SVG** (recommended for vector sharpness).

### Method C: Draw.io / diagrams.net (Editable Academic Blocks)
1. Open [https://app.diagrams.net](https://app.diagrams.net) and create a blank A4 portrait diagram.
2. Select **Arrange -> Insert -> Advanced -> Mermaid...**.
3. Paste the contents of a `.mmd` file and click **Insert**, then use **File -> Export as -> PNG (300 DPI)** or **PDF**.
