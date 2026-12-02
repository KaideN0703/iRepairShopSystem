# 10 — Data Flow Diagram (DFD)

## 1. DFD Level 0 (Context Data Flow)

```mermaid
flowchart LR
    Customer(["Customer"])
    Staff(["Staff Users"])
    SMTP(["SMTP Mail Server"])
    S3(["Amazon S3"])

    Sys(("0.0\niRepairLink\nSystem"))

    Customer -->|"Ticket + Last 4, Messages"| Sys
    Sys -->|"Status, Photos, Replies"| Customer
    Sys -->|"Receipts & Alerts"| SMTP
    SMTP -->|"Email Updates"| Customer

    Staff -->|"Intake, Quotes, Parts, Pay"| Sys
    Sys -->|"Dashboards, Invoices, Reports"| Staff

    Sys -->|"Off-site Snapshots"| S3
    Sys -->|"Backup & Low-Stock Mail"| SMTP
```

---

## 2. DFD Level 1 (Core Processes & Data Stores)

```mermaid
flowchart TB
    ExtCust(["Customer"])
    ExtTech(["Technician"])
    ExtCashier(["Cashier"])
    ExtAdmin(["Admin / Inventory"])
    ExtMail(["SMTP / S3"])

    P1(("1.0\nAuth & RBAC"))
    P2(("2.0\nIntake & History"))
    P3(("3.0\nDiagnosis & Quote"))
    P4(("4.0\nRepair & Parts"))
    P5(("5.0\nPayment & Release"))
    P6(("6.0\nPortal & Alerts"))
    P7(("7.0\nReports & Backup"))

    D1[("D1: Users & Roles")]
    D2[("D2: Customers & Devices")]
    D3[("D3: Tickets & Quotes")]
    D4[("D4: Parts & Suppliers")]
    D5[("D5: Invoices & Revenue")]
    D6[("D6: Warranties")]
    D7[("D7: Messages & Alerts")]
    D8[("D8: Audit & Backups")]

    ExtTech & ExtCashier & ExtAdmin -->|"Credentials"| P1 <--> D1
    P1 -->|"Login Audit"| D8

    ExtTech -->|"Customer & Device"| P2 --> D2 & D3 & D8
    ExtTech -->|"Findings & Quotes"| P3 <--> D3
    P3 -->|"Approved Quote"| D5
    P3 -->|"Status Update"| P6

    ExtTech -->|"Parts & Photos"| P4 <--> D4
    P4 --> D3
    P4 -->|"Low Stock"| P6

    ExtCashier -->|"Payment & Signature"| P5 <--> D5
    P5 -->|"Released"| D3
    P5 -->|"New Warranty"| D6
    P5 -->|"Receipt Event"| P6

    ExtCust -->|"Lookup & Msg"| P6 <--> D3 & D2
    P6 --> D7
    P6 -->|"Emails"| ExtMail

    ExtAdmin -->|"Users, Stock, Config"| P7 <--> D4 & D8
    P7 -->|"Read Metrics"| D3 & D5
    P7 -->|"Snapshots"| ExtMail
```

---

## 3. Explicit Data Flow Summary by Boundary

| Flow | Source -> Target | Payload / Sensitive Fields | Storage / Transport |
|---|---|---|---|
| **Staff Auth** | Browser -> `AuthController` -> `sessions` | `email`, `password` (bcrypt verified), CSRF token, session cookie | HTTPS/HTTP Session Cookie (`http_only=true`, `same_site=lax`) |
| **Customer & History Intake** | `intake.blade.php` -> `RepairTicketService` -> DB | `name`, `mobile`, `mobile_last4`, `email`, `address`, `serial_imei`, `previous_problem`, `previous_repair_performed` | MySQL/SQLite ACID transaction |
| **Quotation & Billing Sync** | `RepairTicketService` -> `InvoicePaymentService` -> `invoices` | `parts_cost`, `labor_cost`, `service_fee`, `discount`, `estimated_total`, `approved_quotation_id` | MySQL/SQLite ACID transaction |
| **Counter Settlement** | `invoices/show.blade.php` -> `InvoicePaymentService` -> `invoices` + `monthly_revenues` | `payment_method`, `amount_received`, `change_given`, `payment_reference`, `signature_svg_path` | Pessimistic lock (`lockForUpdate()`) |
| **Portal Verification** | `GET /track` -> `CustomerPortalService` -> `portal/track.blade.php` | Inputs: `ref`, `phone` (4 digits). Output excludes `technician_remarks` | Read-only query; public photo URLs |
| **Off-site Backup** | `BackupService` -> `storage/app/backups/` -> SMTP / S3 | Full `.sqlite` file copy or `.sql` dump (includes `users` hashes and `shop_settings.mail_password`) | Email attachment / S3 stream |
