# Shop Manager Flowchart Documentation

**System:** iRepair Gadget Service Center — Repair Shop Management System  
**Role:** Shop Manager (`Shop Manager`)  
**Document:** Role-Based Workflow Specification & Flowchart  
**Target Audience:** Academic Panel, Operations Supervisors, Technical Evaluators

---

## 1. Role Overview & Scope of Authority

The **Shop Manager** oversees daily floor operations, team productivity, customer intake, inventory replenishment, and counter revenue reconciliation. Based on `RolePermission::DEFAULT_MATRIX` and authorization policies:
1. **Full Operational Oversight:** Permitted access to `Customers`, `Repairs & Devices`, `Parts Inventory`, `Suppliers`, `Job Orders & Invoices`, `Warranty`, `Technicians`, `Reports`, and `Audit Trail`.
2. **Billing & Revenue Authority:** Explicitly authorized under `InvoicePolicy::recordPayment` to manage invoices, record customer payments, apply shop discounts, re-send payment receipt emails on-demand (`/invoices/{invoice}/email-receipt`), and supervise counter cash handling alongside Cashiers.
3. **Team Supervision:** Manages technician assignments on repair tickets, reviews bench queues and workloads, registers technician profiles, and tracks performance metrics (`/technicians`).
4. **Boundary Restrictions:** In contrast to the Administrator, the Shop Manager **cannot** access `/users` (modifying roles, credentials, or permission matrix flags), `/backups` (creating or restoring database snapshots), or `/settings` (modifying shop parameters or SMTP mail credentials), ensuring strict segregation of duties.

---

## 2. Visual Flowchart (Mermaid)

```mermaid
%%{init: {"theme": "base", "themeVariables": {"background": "#ffffff", "primaryColor": "#ffffff", "primaryTextColor": "#000000", "primaryBorderColor": "#000000", "lineColor": "#000000", "secondaryColor": "#ffffff", "tertiaryColor": "#ffffff", "clusterBkg": "#ffffff", "clusterBorder": "#000000", "edgeLabelBackground": "#ffffff", "fontFamily": "Arial, Helvetica, sans-serif", "fontSize": "13px"}, "flowchart": {"curve": "linear", "nodeSpacing": 30, "rankSpacing": 38, "padding": 10, "htmlLabels": true}}}%%
flowchart TD
    S(["Start"]) --> L1[/"Input Shop Manager email and password"/]
    L1 --> L2{"Credentials valid and<br>account active?"}
    L2 -->|No| L3[/"Display authentication error message"/]
    L3 --> L1
    L2 -->|Yes| L4["Start session and record sign-in<br>in Login History audit log"]
    L4 --> DASH[/"Display Dashboard bench queue, ready-for-pickup<br>count, low-stock parts and YTD income"/]
    DASH --> SEL[/"Select management or operational module"/]

    %% ---------- 1. Team & Technician Management ----------
    SEL --> D1{"Manage Technicians<br>or assignments?"}
    D1 -->|Yes| T1[/"View technician profiles, active workload<br>and assigned jobs queue"/]
    T1 --> T2{"Add or update<br>technician profile?"}
    T2 -->|Yes| T3[/"Input name, email, contact number<br>and specialty"/]
    T3 --> T4["Save technician profile and credentials"]
    T4 --> LOG_ACT
    T2 -->|No| T5["Assign or reassign technician to<br>open repair tickets"]
    T5 --> LOG_ACT

    %% ---------- 2. Reports & Analytics ----------
    D1 -->|No| D2{"View Reports and<br>Business Analytics?"}
    D2 -->|Yes| R1[/"Select report category (Repairs, Technicians,<br>Inventory, Best-selling parts, Income, Customers)<br>and period (YTD, 6 months, 3 months)"/]
    R1 --> R2[/"Review data table, summaries and CSV preview"/]
    R2 --> R3{"Export report<br>to CSV file?"}
    R3 -->|Yes| R4[/"Download generated CSV export"/]
    R4 --> NEXT_TASK
    R3 -->|No| NEXT_TASK

    %% ---------- 3. Repairs, Customers & Counter Billing ----------
    D2 -->|No| D3{"Oversee Repairs, Customers<br>or Counter Billing?"}
    D3 -->|Yes| OP1{"Process repair ticket<br>or customer intake?"}
    OP1 -->|Yes| OP2["Register customer, create repair tickets (RS-XXXX),<br>update bench status, upload photos or resend status email"]
    OP2 --> LOG_ACT
    OP1 -->|No| OP3["Manage counter invoices, apply approved discounts,<br>record payments (Cash, GCash, Bank transfer),<br>issue official receipts and email receipts"]
    OP3 --> LOG_ACT

    %% ---------- 4. Inventory, Suppliers & Warranty ----------
    D3 -->|No| D4{"Manage Inventory, Suppliers<br>or Warranty claims?"}
    D4 -->|Yes| S1{"Manage Parts Inventory<br>or Suppliers?"}
    S1 -->|Yes| S2["Review stock levels, adjust stock in/out,<br>request reorders and record supplier purchases"]
    S2 --> LOG_ACT
    S1 -->|No| S3["Inspect covered repairs, file warranty claims (WC-XXX)<br>or mark claims as resolved"]
    S3 --> LOG_ACT

    %% ---------- 5. Audit Trail & Restricted Admin Modules ----------
    D4 -->|No| D5{"Inspect Audit<br>Trail logs?"}
    D5 -->|Yes| A1[/"Filter User activity, Inventory changes,<br>Repair history or Login history logs"/]
    A1 --> A2[/"Display chronological audit records"/]
    A2 --> NEXT_TASK
    D5 -->|No| SEC["Restricted Administration modules<br>(Users & Roles, Backups and Settings<br>restricted to Administrator by default)"]
    SEC --> NEXT_TASK

    %% ---------- Logging and Continuation ----------
    LOG_ACT["Record manager action<br>in Audit Trail"] --> NEXT_TASK{"Perform another<br>task?"}
    NEXT_TASK -->|Yes| DASH
    NEXT_TASK -->|No| LO["Log out and invalidate session"]
    LO --> E(["End"])

    classDef default fill:#ffffff,stroke:#000000,stroke-width:1.2px,color:#000000;
```

---

## 3. Step-by-Step Workflow Walkthrough

1. **Authentication:** The Shop Manager enters assigned credentials (e.g., `lea@irepair.com`). The system checks email validity, password hash, and active account status (`is_active = true`), subsequently recording the login event in `AuditLog`.
2. **Operations Dashboard:** The manager monitors bench throughput, open jobs categorized by priority and due date, devices ready for pickup, critical stock levels, and monthly revenue performance.
3. **Team Supervision (`TeamReportController::technicians`):**
   - Reviews each technician’s current workload and ticket assignment counts.
   - Enters new technician accounts (`User` with role `Technician`) or updates contact information and technical specialties.
   - Assigns or reallocates unassigned tickets from `/repairs` or ticket detail drawers.
4. **Business Analytics & Reporting (`TeamReportController::reports`):**
   - Accesses business intelligence across seven tabs: `Repairs`, `Technician performance`, `Inventory`, `Best-selling parts`, `Income`, `Customers`, and `Analytics`.
   - Filters reports by YTD, 6-month, or 3-month date ranges and initiates streamed CSV exports (`reports.export`).
5. **Operational Interventions:**
   - **Repairs & Intake:** Performs customer registrations, drop-off intakes (`RS-XXXX`), customer portal message replies, stage photo verifications, and on-demand resending of repair status update emails (`repairs.resend-email`).
   - **Counter Invoices & Billing:** Validates invoice items, applies authorized discounts, logs counter payments via `Cash`, `GCash`, or `Bank transfer`, prints official receipts, and resends payment receipt emails on-demand (`invoices.email-receipt`).
6. **Stock & Warranty Coordination:**
   - Authorizes inventory adjustments, logs supplier purchases, monitors restock movements, and reviews warranty claims (`WC-XXX`).
7. **Compliance & Audit Verification:**
   - Inspects `Audit Trail` logs for accountability across all staff actions. Administrative system modules (`Users & Roles`, `Backup and Restore`, and `Settings`) remain restricted to the `Administrator` role by default.

---

## 4. Key Inputs, Outputs, and Decisions

| Step / Decision | Type | Inputs / Conditions | Outputs / System Impact |
| :--- | :--- | :--- | :--- |
| **Manage Technicians** | Decision | Add technician or reassign job | Updates `technician_id` on `RepairTicket` or creates `User` (role: `Technician`) |
| **Generate Report** | Process | Selected Tab & Period (`ytd`, `6m`, `3m`) | Tabular report view + downloadable CSV file (`irepair-[tab]-[date].csv`) |
| **Authorize Payment / Discount** | Process | Payment method, amount received, discount | Sets `Invoice.payment_status = 'Paid'`, calculates change, updates `MonthlyRevenue` |
| **Resend Emails** | Process | Selected ticket or invoice, recipient email | Dispatches real-time status update or payment receipt email via `EmailService` |
| **Access Users / Backups / Settings** | Decision | Policy check (`UserPolicy`, `hasModuleAccess`) | Request blocked with HTTP `403` (segregation of duty from Administrator) |

---

## 5. Exporting for Academic Papers & Slides

- **High-Resolution PNG (300 DPI):**
  ```bash
  npx -y @mermaid-js/mermaid-cli -i docs/flowcharts/shop-manager-flowchart.mmd -o docs/flowcharts/shop-manager-flowchart.png -b white -s 3
  ```
- **Vector Graphics (SVG):**
  ```bash
  npx -y @mermaid-js/mermaid-cli -i docs/flowcharts/shop-manager-flowchart.mmd -o docs/flowcharts/shop-manager-flowchart.svg -b white
  ```
