# Cashier Flowchart Documentation

**System:** iRepair Gadget Service Center — Repair Shop Management System  
**Role:** Cashier (`Cashier`)  
**Document:** Role-Based Workflow Specification & Flowchart  
**Target Audience:** Academic Panel, Financial Auditors, Front-Desk Supervisors

---

## 1. Role Overview & Scope of Authority

The **Cashier** is the primary front-of-house operator responsible for counter intake, invoice finalization, payment collection, and device release. In accordance with the system's design and permissions matrix:
1. **Front-Desk Intake & Customer Records:** Registers walk-in customers (`Customer`), accesses direct one-click intake with prefilled customer profiles from the customer list (`/repairs/create?customer_id=...`), records device intake data (`Device`), and generates official repair tickets (`RepairTicket`) with printable QR tracking slips.
2. **Counter Billing & Payment Collection:** Under `InvoicePolicy::recordPayment`, handles counter billing for completed repairs. Adds retail add-ons (e.g., tempered glass, cases), removes custom line items, enters authorized customer discounts, computes change, records payments via `Cash`, `GCash`, or `Bank transfer`, and dispatches official receipts.
3. **Receipt Generation & Email Re-dispatch:** Dispatches automated email receipts, provides on-demand receipt re-emailing (`/invoices/{invoice}/email-receipt`), prints physical official receipts, enforces the mandatory customer signature on release, and transitions tickets to `'Released'`.
4. **Customer Communication:** Replies to customer messages on the portal and uses the one-click Resend Email action on ticket drawers (`/repairs/{repairTicket}/resend-email`) to push status updates directly to customers.
5. **Post-Release Warranty Services:** Checks warranty validity on returning devices, files warranty claims (`WarrantyClaim`) for non-expired repairs, and updates claim status.

---

## 2. Visual Flowchart (Mermaid)

```mermaid
%%{init: {"theme": "base", "themeVariables": {"background": "#ffffff", "primaryColor": "#ffffff", "primaryTextColor": "#000000", "primaryBorderColor": "#000000", "lineColor": "#000000", "secondaryColor": "#ffffff", "tertiaryColor": "#ffffff", "clusterBkg": "#ffffff", "clusterBorder": "#000000", "edgeLabelBackground": "#ffffff", "fontFamily": "Arial, Helvetica, sans-serif", "fontSize": "13px"}, "flowchart": {"curve": "linear", "nodeSpacing": 30, "rankSpacing": 38, "padding": 10, "htmlLabels": true}}}%%
flowchart TD
    S(["Start"]) --> L1[/"Input Cashier email and password"/]
    L1 --> L2{"Credentials valid and<br>account active?"}
    L2 -->|No| L3[/"Display authentication error message"/]
    L3 --> L1
    L2 -->|Yes| L4["Start session and record sign-in<br>in Audit Trail"]
    L4 --> DASH[/"Display Dashboard, ready-for-pickup<br>tickets and ticket code lookup"/]
    DASH --> SEL[/"Select Cashier operation"/]

    %% ---------- 1. Customer Registration and Repair Intake ----------
    SEL --> D1{"Customer registration<br>or repair intake?"}
    D1 -->|Yes| I1{"Is customer already<br>in database?"}
    I1 -->|No| I2[/"Input customer name, mobile number,<br>email and address"/]
    I2 --> I3["Create customer record"]
    I1 -->|Yes| I4["Select existing customer (or click<br>Intake Device with prefilled ID)"]
    I3 --> I5
    I4 --> I5{"Register a new<br>repair ticket?"}
    I5 -->|No| LOG_ACT
    I5 -->|Yes| I6[/"Input device details, problem,<br>optional estimate, drop-off photo<br>and assigned technician"/]
    I6 --> I7{"Estimate entered without<br>agreement checkbox?"}
    I7 -->|Yes| I8[/"Display error: confirm customer<br>agreed to estimate"/]
    I8 --> I6
    I7 -->|No| I9["Create device, repair ticket ('Received')<br>and unpaid invoice for Technician bench"]
    I9 --> I10[/"Output reference RS-XXXX, portal<br>QR slip and printable device tag"/]
    I10 --> LOG_ACT

    %% ---------- 2. Job Orders, Invoices and Counter Payments ----------
    D1 -->|No| D2{"Process invoice or<br>counter payment?"}
    D2 -->|Yes| P1["Open ticket invoice synchronized<br>with parts, labor and service fee"]
    P1 --> P2{"Manage line items<br>or discount?"}
    P2 -->|Yes| P3[/"Add retail add-on, remove custom item<br>or apply customer discount"/]
    P3 --> P4
    P2 -->|No| P4[/"Input payment method (Cash, GCash or<br>Bank transfer), amount received<br>and reference number"/]
    P4 --> P5["Compute change, mark invoice 'Paid'<br>and update Monthly Revenue"]
    P5 --> P6{"Valid customer<br>email on file?"}
    P6 -->|Yes| P7[/"Email payment receipt (or use<br>resend receipt button anytime)"/]
    P6 -->|No| P8
    P7 --> P8[/"Print official counter receipt"/]
    P8 --> LOG_ACT

    %% ---------- 3. Device Release and Customer Messaging ----------
    D2 -->|No| D3{"Release device or<br>communicate with customer?"}
    D3 -->|Yes| R_COMM{"Select customer<br>action?"}
    R_COMM -->|Reply Portal| R2[/"Input staff reply message"/]
    R2 --> R3["Save message, create notification<br>and email customer if enabled"]
    R3 --> LOG_ACT

    R_COMM -->|Resend Status Email| R_RESEND[/"Click Resend Email in ticket drawer<br>to dispatch latest status update"/]
    R_RESEND --> LOG_ACT

    R_COMM -->|Release Device| R4["Update ticket status to 'Completed'"]
    R4 --> R5[/"Input customer release signature<br>(typed full name or drawn pad)"/]
    R5 --> R6{"Customer signature<br>provided?"}
    R6 -->|No| R7[/"Display error: customer must sign<br>before device release"/]
    R7 --> R5
    R6 -->|Yes| R8["Update status to 'Released', save<br>signature and generate Warranty record"]
    R8 --> R9[/"Release device to customer and<br>hand over warranty claim slip"/]
    R9 --> LOG_ACT

    %% ---------- 4. Warranty Claims and Notifications ----------
    D3 -->|No| W1{"Manage warranty<br>claim?"}
    W1 -->|Yes| W2{"File a new<br>warranty claim?"}
    W2 -->|Yes| W3{"Is warranty<br>expired?"}
    W3 -->|Yes| W4[/"Display error: expired warranty<br>cannot file a claim"/]
    W4 --> NEXT_TASK
    W3 -->|No| W5[/"Input recurring issue description"/]
    W5 --> W6["Create WarrantyClaim ('Open') and<br>log event on repair ticket"]
    W6 --> LOG_ACT
    W2 -->|No| W7["Toggle existing claim status<br>('Open' or 'Resolved')"]
    W7 --> LOG_ACT
    W1 -->|No| N1[/"View Devices list or<br>System Notifications"/]
    N1 --> NEXT_TASK

    %% ---------- Audit Recording and Continuation ----------
    LOG_ACT["Record Cashier action in Audit Trail"] --> NEXT_TASK{"Perform another<br>Cashier task?"}
    NEXT_TASK -->|Yes| DASH
    NEXT_TASK -->|No| LO["Log out and invalidate session"]
    LO --> E(["End"])

    classDef default fill:#ffffff,stroke:#000000,stroke-width:1.2px,color:#000000;
```

---

## 3. Step-by-Step Workflow Walkthrough

1. **Front-Desk Sign-In:** The Cashier authenticates at `/login` using their registered email and password. Upon validation, a sign-in log entry is recorded in `AuditLog` and the counter dashboard opens.
2. **Customer Registration & Device Intake (`RepairTicketController::create`, `store`):**
   - The Cashier registers new customers with contact details or selects an existing profile. From `/customers`, clicking **Intake Device** automatically pre-fills the customer.
   - Enters device specifications, reported issue, accessories, drop-off photograph, and assigned technician.
   - If an initial estimate is provided, the cashier must check the confirmation that the customer agreed to the estimate (`estimate_agreed`).
   - Upon creation, the ticket is registered (`RS-XXXX`), an unpaid invoice (`INV-XXXX`) is initialized, and a claim slip with the customer tracking QR code and a printable device tag are produced.
3. **Counter Billing & Settlement (`InvoiceController::recordPayment`, `emailReceipt`):**
   - Once a device is marked `'Ready for pickup'`, the Cashier opens the ticket invoice.
   - If needed, custom retail items (e.g., screen protectors, chargers) can be added or deleted, and shop discounts can be applied.
   - The Cashier enters payment method (`Cash`, `GCash`, or `Bank transfer`), amount received, and reference number.
   - The system validates that the payment meets or exceeds the balance, computes change due, marks the invoice `'Paid'`, updates `MonthlyRevenue`, dispatches an automated email receipt, and prints an official counter receipt.
   - The Cashier can also click **Email Receipt** to resend or send the payment receipt to any specified email address.
4. **Customer Messaging & Status Re-dispatch:**
   - Responds to customer inquiries submitted through the tracking portal.
   - Uses the **Resend Email** button on the repair drawer to immediately trigger a fresh status notification email to the customer.
5. **Mandatory Signature & Device Handover (`RepairTicketController::updateDetails`):**
   - When the customer arrives to claim the device, staff update status to `'Completed'`.
   - The customer enters their digital release signature (typed full name or drawn signature pad).
   - Once signed, the ticket is transitioned to `'Released'`, setting `released_at`, and an active `Warranty` record is automatically generated based on shop settings.
6. **Warranty Servicing (`WarrantyController`):**
   - For returned repairs, the Cashier verifies whether warranty coverage is active. If active, an `'Open'` warranty claim (`WC-XXX`) is registered; if expired, claim creation is disallowed.

---

## 4. Key Inputs, Outputs, and Decisions

| Step / Decision | Type | Inputs / Conditions | Outputs / System Impact |
| :--- | :--- | :--- | :--- |
| **Estimate Agreement Check** | Decision | `agreed_estimate` amount entered | Validates `estimate_agreed == true`; blocks submission if unchecked |
| **Invoice Customization** | Process | Line item description, amount, discount | Recalculates `subtotal`, `tax`, `discount`, and `total_amount` |
| **Record Payment** | Process | Method (`Cash`, `GCash`, `Bank`), amount received | Sets `payment_status = 'Paid'`; updates `MonthlyRevenue`; emails receipt |
| **Resend Receipt / Status Email** | Process | Recipient email, invoice / ticket ID | Dispatches fresh transactional email via `EmailService` |
| **Enforce Release Signature** | Decision | `signature_data` (text or base64) | Blocks transition to `'Released'` without signature; creates `Warranty` upon release |
| **Check Warranty Validity** | Decision | `Warranty.end_date >= now()` | Permits creating `WarrantyClaim` (`WC-XXX`) or rejects expired claim |

---

## 5. Exporting for Academic Papers & Slides

- **High-Resolution PNG (300 DPI):**
  ```bash
  npx -y @mermaid-js/mermaid-cli -i docs/flowcharts/cashier-flowchart.mmd -o docs/flowcharts/cashier-flowchart.png -b white -s 3
  ```
- **Vector Graphics (SVG):**
  ```bash
  npx -y @mermaid-js/mermaid-cli -i docs/flowcharts/cashier-flowchart.mmd -o docs/flowcharts/cashier-flowchart.svg -b white
  ```
