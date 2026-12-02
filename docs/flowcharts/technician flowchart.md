# Technician Flowchart Documentation

**System:** iRepair Gadget Service Center — Repair Shop Management System  
**Role:** Technician (`Technician`)  
**Document:** Role-Based Workflow Specification & Flowchart  
**Target Audience:** Academic Panel, Technical Evaluators, Workshop Supervisors

---

## 1. Role Overview & Scope of Authority

The **Technician** handles diagnosis, bench repair execution, parts allocation, quality testing, and customer progress communication. In accordance with `RolePermission::DEFAULT_MATRIX` and system policies:
1. **Bench Queue Management:** Accesses open repair tickets assigned to them or unassigned in the shop bench queue (`/repairs` and ticket drawers).
2. **Device Diagnosis & Quotations:** Conducts pre-repair inspections (`powers_on`, `accessories_received`, `sim_sd_removed`, `backup_offered`), documents technical findings (assisted by keyword-based fault suggestions), specifies customer explanations, and enters labor costs and bench service fees that directly synchronize with customer quotation totals.
3. **Parts Requisition & Low-Stock Alerts:** Requisitions replacement parts from stock, initiates stock movements (`used` or `returned`), triggers low-stock alerts (creating system notifications and automated email alerts via `EmailService`), adjusts inventory (stock in/out), and prints shelf bin QR labels (`/parts`).
4. **Repair Documentation & Quality Testing:** Uploads multi-stage photographic evidence (`before_front`, `before_back`, `during`, `after`), records timeline notes, replies to customer portal inquiries, executes on-demand status email resending (`/repairs/{repairTicket}/resend-email`), conducts operational testing, and marks devices `'Ready for pickup'`.
5. **Billing Boundaries:** Technicians can view repair invoices to monitor repair charges, but cannot record counter payments, apply customer payment discounts, or finalize invoice payments (restricted to Cashier, Shop Manager, and Administrator).

---

## 2. Visual Flowchart (Mermaid)

```mermaid
%%{init: {"theme": "base", "themeVariables": {"background": "#ffffff", "primaryColor": "#ffffff", "primaryTextColor": "#000000", "primaryBorderColor": "#000000", "lineColor": "#000000", "secondaryColor": "#ffffff", "tertiaryColor": "#ffffff", "clusterBkg": "#ffffff", "clusterBorder": "#000000", "edgeLabelBackground": "#ffffff", "fontFamily": "Arial, Helvetica, sans-serif", "fontSize": "13px"}, "flowchart": {"curve": "linear", "nodeSpacing": 30, "rankSpacing": 38, "padding": 10, "htmlLabels": true}}}%%
flowchart TD
    S(["Start"]) --> L1[/"Input Technician email and password"/]
    L1 --> L2{"Credentials valid and<br>account active?"}
    L2 -->|No| L3[/"Display authentication error message"/]
    L3 --> L1
    L2 -->|Yes| L4["Start session and record sign-in<br>in Audit Trail"]
    L4 --> DASH[/"Display Dashboard bench queue, open<br>repairs and QR or code scanner"/]
    DASH --> SEL[/"Select Technician task"/]

    %% ---------- 1. Repair Diagnosis, Parts Usage and Bench Progress ----------
    SEL --> D1{"Work on a<br>repair ticket?"}
    D1 -->|Yes| B1["Open repair ticket RS-XXXX and<br>update status to 'Diagnosing'"]
    B1 --> B2[/"Complete checklist (powers on, sim/sd, backup);<br>enter findings, explanation, labor and fee"/]
    B2 --> B3["Save diagnosis and synchronize<br>Invoice and Customer Portal quotation"]
    B3 --> B4{"Are replacement<br>parts required?"}
    B4 -->|Yes| B5{"Sufficient part<br>stock available?"}
    B5 -->|No| B6["Update status to 'Waiting for parts'<br>and request part reorder"]
    B6 --> B7["Restock part when available<br>in Parts Inventory"]
    B7 --> B5
    B5 -->|Yes| B8["Attach part to ticket, deduct stock<br>and synchronize Invoice items"]
    B8 --> B9{"Stock at or below<br>reorder level?"}
    B9 -->|Yes| B10["Create low inventory notification<br>and dispatch email alert if configured"]
    B9 -->|No| B11
    B10 --> B11
    B4 -->|No| B11["Update status to 'Under repair'"]
    B11 --> B12[/"Upload stage photos (before, during, after);<br>add notes, reply to messages or resend status email"/]
    B12 --> B13["Update status to 'Testing'<br>and verify device operation"]
    B13 --> B14{"Did the device<br>pass testing?"}
    B14 -->|No| B11
    B14 -->|Yes| B15["Update status to 'Ready for pickup'<br>and notify customer via email and portal"]
    B15 --> LOG_ACT

    %% ---------- 2. Parts Inventory Operations ----------
    D1 -->|No| D2{"Manage Parts<br>Inventory?"}
    D2 -->|Yes| INV1{"Add or edit a<br>part record?"}
    INV1 -->|Yes| INV2[/"Input part name, code, supplier,<br>unit price, stock and reorder level"/]
    INV2 --> INV3["Save part record and link supplier"]
    INV3 --> LOG_ACT
    INV1 -->|No| INV4["Scan or select part to adjust stock<br>(in or out), request reorder<br>or print QR bin labels"]
    INV4 --> INV5{"Stock out dropped<br>to reorder level?"}
    INV5 -->|Yes| INV6["Create low inventory notification<br>and trigger email alert"]
    INV5 -->|No| LOG_ACT
    INV6 --> LOG_ACT

    %% ---------- 3. Warranty Claims and Customer Records ----------
    D2 -->|No| W1{"Inspect or update<br>warranty claim?"}
    W1 -->|Yes| W2[/"View Warranty records and<br>open claims (WC-XXX)"/]
    W2 --> W3["File claim on active warranty or<br>toggle claim ('Open' or 'Resolved')"]
    W3 --> LOG_ACT
    W1 -->|No| C1[/"View or update Customer and<br>Device records or Notifications"/]
    C1 --> NEXT_TASK

    %% ---------- Audit Recording and Continuation ----------
    LOG_ACT["Record Technician activity in<br>Ticket Log and Audit Trail"] --> NEXT_TASK{"Perform another<br>Technician task?"}
    NEXT_TASK -->|Yes| DASH
    NEXT_TASK -->|No| LO["Log out and invalidate session"]
    LO --> E(["End"])

    classDef default fill:#ffffff,stroke:#000000,stroke-width:1.2px,color:#000000;
```

---

## 3. Step-by-Step Workflow Walkthrough

1. **Authentication & Bench Selection:** The Technician signs in (`jun@irepair.com`). The Dashboard loads jobs assigned to them, organized by estimated completion date, alongside high-priority repair flags. The technician can also use the topbar scanner modal to scan device tags (`RS-XXXX`) or part codes (`P-XXX`).
2. **Diagnosis & Quotation Setup (`RepairTicketController::updateDetails`):**
   - The ticket status is advanced to `'Diagnosing'`.
   - The technician completes the intake condition checklist: `powers_on`, `accessories_received`, `sim_sd_removed`, and `backup_offered`.
   - Enters technical findings (supported by automated keyword suggestions for screen, battery, port, liquid, and storage faults), customer explanations, and recommended repairs.
   - Enters `labor_cost` and `service_fee`. Upon saving, `InvoicePaymentService::syncInvoiceForTicket` recalculates the invoice totals and updates the public tracking quotation.
3. **Parts Allocation & Low-Stock Alerts (`RepairTicketController::attachPart`):**
   - If replacement parts are required, the technician selects from inventory.
   - If the part is out of stock, the status is set to `'Waiting for parts'` and a reorder is requested.
   - If stock is sufficient, attaching the part creates a `RepairTicketPart` entry, decrements `Part.stock_quantity`, creates a `StockMovement` of type `'used'`, and appends a line item to the invoice. If stock drops to or below `reorder_level`, a `LowStockDetected` event fires, creating a system alert and dispatching an email notification via `EmailService`.
4. **Repair Execution, Quality Testing & Customer Communication:**
   - The technician advances the ticket to `'Under repair'`, uploads photographs for diagnostic stages (`before_front`, `before_back`, `during`, `after`), adds internal bench notes, and responds to messages from the Customer Portal.
   - The technician can click **Resend Email** in the ticket drawer to push a real-time status update to the customer.
   - The status is transitioned to `'Testing'`. If tests fail, the device reverts to `'Under repair'`.
   - Once testing succeeds, the status is updated to `'Ready for pickup'`, triggering automated system notifications and sending an alert email to the customer.
5. **Inventory Maintenance & Warranty Inspections:**
   - Technicians can add or modify part records under `/parts`, scan QR shelf bin labels, and perform stock adjustments.
   - Technicians can review customer warranty records under `/warranty` and toggle claim states (`'Open'` / `'Resolved'`).

---

## 4. Key Inputs, Outputs, and Decisions

| Step / Decision | Type | Inputs / Conditions | Outputs / System Impact |
| :--- | :--- | :--- | :--- |
| **Complete Diagnosis** | Process | Inspection checklist, findings, labor, fee | Syncs linked `Invoice` and portal quotation; logs ticket history |
| **Attach Part** | Decision | Selected `Part` ID, stock quantity | Decrements `Part.stock_quantity`; logs `StockMovement` (`used`); appends invoice item |
| **Stock <= Reorder Level?** | Decision | `Part.stock_quantity <= reorder_level` | Dispatches `LowStockDetected` event; creates system notification; emails alert |
| **Pass Quality Testing?** | Decision | Bench test inspection | Reverts to `'Under repair'` or advances to `'Ready for pickup'` |
| **Resend Status Email** | Process | Recipient customer email, ticket ID | Dispatches updated status email to customer via `EmailService` |
| **Inspect Warranty Claim** | Process | `WarrantyClaim` model ID | Toggles status between `'Open'` and `'Resolved'`; logs to ticket audit |

---

## 5. Exporting for Academic Papers & Slides

- **High-Resolution PNG (300 DPI):**
  ```bash
  npx -y @mermaid-js/mermaid-cli -i docs/flowcharts/technician-flowchart.mmd -o docs/flowcharts/technician-flowchart.png -b white -s 3
  ```
- **Vector Graphics (SVG):**
  ```bash
  npx -y @mermaid-js/mermaid-cli -i docs/flowcharts/technician-flowchart.mmd -o docs/flowcharts/technician-flowchart.svg -b white
  ```
