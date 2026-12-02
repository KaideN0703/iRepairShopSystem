# 06. Data Flow Diagram (Level 1 DFD) — iRepairLink

## Overview

This Level 1 Data Flow Diagram decomposes the central `0.0 iRepairLink System` from the Context Diagram into **six core processes** and **six logical data stores** mapped directly to the actual database tables in `database/migrations/`.

**Balanced with Level 0 Context Diagram:**
- Preserves all five external entities: **Customer**, **Technician**, **Cashier**, **Manager**, and **External Email Service (SMTP)**.
- Shows spare-parts inventory consumption cleanly inside Process `4.0` and inventory monitoring inside Process `6.0` without introducing unrelated processes.
- Enforces that billing/payment and device release occur in Process `5.0` **only after** Process `4.0` marks the repair **Ready for Pickup**.

---

## Level 1 Data Flow Diagram (Mermaid)

```mermaid
flowchart TB
    classDef entity fill:#F8FAFC,stroke:#0F172A,stroke-width:2px,color:#0F172A
    classDef process fill:#E0F2FE,stroke:#0369A1,stroke-width:2px,color:#0C4A6E
    classDef store fill:#F1F5F9,stroke:#475569,stroke-width:1.5px,color:#1E293B
    classDef ext fill:#FEF3C7,stroke:#B45309,stroke-width:2px,color:#78350F

    %% External Entities
    E_Cust["Customer"]:::entity
    E_Tech["Technician"]:::entity
    E_Cash["Cashier"]:::entity
    E_Mgr["Manager"]:::entity
    E_Email["External Email Service\n(SMTP)"]:::ext

    %% Level 1 Processes
    P1(["1.0\nManage Customer and\nDevice Registration"]):::process
    P2(["2.0\nManage Device Inspection\nand Diagnosis"]):::process
    P3(["3.0\nManage Repair Estimation\nand Approval"]):::process
    P4(["4.0\nManage Device Repair\nand Status Updates"]):::process
    P5(["5.0\nManage Payment and\nDevice Release"]):::process
    P6(["6.0\nMonitor Shop\nOperations"]):::process

    %% Data Stores (mapped to actual SQL tables)
    D1[("D1: Customers & Devices\n(customers, devices)")]:::store
    D2[("D2: Repair Tickets & History\n(repair_tickets, device_repair_histories,\nrepair_ticket_logs, photos)")]:::store
    D3[("D3: Repair Quotations\n(repair_quotations)")]:::store
    D4[("D4: Parts Inventory\n(parts, repair_ticket_parts,\nstock_movements)")]:::store
    D5[("D5: Invoices & Revenues\n(invoices, invoice_items,\nmonthly_revenues)")]:::store
    D6[("D6: Notifications, Warranties & Audit\n(warranties, system_notifications,\naudit_logs)")]:::store

    %% 1.0 Registration Flows
    E_Cust -- "Personal, Device &\nPrior Repair Info" --> P1
    E_Tech -- "Intake Details &\nRepair History" --> P1
    P1 -- "Save Customer &\nDevice Record" --> D1
    P1 -- "Create Ticket &\nPrior History" --> D2
    P1 -- "Unique Repair Ref #" --> E_Cust
    P1 -- "Intake Audit Log" --> D6

    %% 2.0 Inspection & Diagnosis Flows
    D1 -- "Customer & Device Info" --> P2
    D2 -- "Ticket & Prior History" --> P2
    E_Tech -- "Inspection Findings &\nRecommended Repair" --> P2
    P2 -- "Update Diagnosis &\nStatus (Diagnosing)" --> D2

    %% 3.0 Estimation & Approval Flows
    D2 -- "Diagnosis Details" --> P3
    D4 -- "Part Selling Prices" --> P3
    E_Tech -- "Cost Estimate\n(Parts, Labor, Fees)" --> P3
    P3 -- "Save Quotation" --> D3
    P3 -- "Quotation & Estimated Cost" --> E_Cust
    E_Cust -- "Approve / Decline\nDecision" --> P3
    E_Tech -- "Record Walk-In\nApproval / Decline" --> P3
    P3 -- "Update Approval Status" --> D3
    P3 -- "Update Ticket Status\n(Approved or Declined)" --> D2
    P3 -- "Sync Unpaid Approved Invoice" --> D5
    P3 -- "Status Update Email" --> E_Email

    %% 4.0 Repair & Status Updates Flows
    D2 -- "Approved Repair Ticket" --> P4
    D3 -- "Approved Quotation" --> P4
    E_Tech -- "Repair Progress, Parts Used\n& Ready-for-Pickup Status" --> P4
    P4 -- "Deduct Stock &\nLog Part Usage" --> D4
    D4 -- "Stock Availability &\nLow-Stock Trigger" --> P4
    P4 -- "Update Status, Work Performed\n& Repair Timeline" --> D2
    P4 -- "Sync Final Ready-for-Pickup\nInvoice" --> D5
    P4 -- "Log Pickup / Low-Stock\nNotifications" --> D6
    P4 -- "Pickup & Low-Stock Emails" --> E_Email
    E_Cust -- "Tracking Ref # Lookup" --> P4
    P4 -- "Live Repair Status" --> E_Cust

    %% 5.0 Payment & Device Release Flows
    D5 -- "Ready-for-Pickup\nApproved Invoice" --> P5
    D2 -- "Repair Ready Status" --> P5
    P5 -- "Invoice Total Due" --> E_Cash
    E_Cust -- "Payment (Cash/GCash/\nBank Transfer) & Signature" --> P5
    E_Cash -- "Record Payment &\nRelease Confirmation" --> P5
    P5 -- "Mark Paid, Store Receipt &\nUpdate Monthly Revenue" --> D5
    P5 -- "Mark Ticket Released &\nSave Signature" --> D2
    P5 -- "Create Warranty &\nAudit Log" --> D6
    P5 -- "Payment Receipt &\nRelease Confirmation" --> E_Cust
    P5 -- "Payment Receipt &\nRelease Emails" --> E_Email

    %% 6.0 Monitor Shop Operations Flows (Read-Only)
    E_Mgr -- "Report & Dashboard\nFilter Requests" --> P6
    D1 -- "Customer Counts" --> P6
    D2 -- "Repair Queue & Turnaround" --> P6
    D4 -- "Stock Levels & Valuation" --> P6
    D5 -- "Revenue & Payment Data" --> P6
    D6 -- "Audit Logs & Alerts" --> P6
    P6 -- "Dashboards, Reports,\nCSV Exports & Audit Views" --> E_Mgr
```

---

## Process & Data Store Mapping

### Level 1 Processes

| Process ID | Process Name | Primary Actors | Key System Logic (Actual Codebase) |
| :---: | :--- | :--- | :--- |
| **1.0** | **Manage Customer and Device Registration** | Customer, Technician | `RepairTicketController::store` → `RepairTicketService::registerIntake` creates `customers`, `devices`, `repair_tickets` (unique `RS-XXXX`), and `device_repair_histories`. |
| **2.0** | **Manage Device Inspection and Diagnosis** | Technician | `RepairTicketController::updateDetails` → `RepairTicketService::updateDetails` saves `findings`, `recommended_repair`, `physical_condition`, and updates status to `Diagnosing`. |
| **3.0** | **Manage Repair Estimation and Approval** | Technician, Customer | `RepairTicketService::createQuotation` & `recordQuotationDecision` (via staff counter or `/track` portal) saves versioned `repair_quotations`, handles `Approved` vs. `Estimate Declined`, and syncs an unpaid `invoices` draft upon approval. |
| **4.0** | **Manage Device Repair and Status Updates** | Technician, Customer | `RepairTicketService::updateStatus`, `attachPart`, `uploadPhoto`, and `CustomerPortalService::lookupTicket` handle repair progress, deduct `parts` via `stock_movements`, trigger `LowStockDetected`, mark `Ready for Pickup`, and send pickup notifications. |
| **5.0** | **Manage Payment and Device Release** | Cashier, Customer | `InvoicePaymentService::recordPayment` & `releaseDevice` validate `Ready for Pickup` + `Approved`, record `Cash`/`GCash`/`Bank transfer` payments, update `monthly_revenues`, mark ticket `Released`, email receipts, and auto-create a `warranties` record. |
| **6.0** | **Monitor Shop Operations** | Manager | `DashboardController::index`, `TeamReportController::reports` / `exportCsv`, and `AdminController::audit` read operational, financial, inventory, and audit metrics without altering repair records. |

### Data Stores Mapped to Database Tables

| Store ID | Logical Data Store | Backing Database Tables |
| :---: | :--- | :--- |
| **D1** | Customers & Devices | `customers`, `devices` |
| **D2** | Repair Tickets & History | `repair_tickets`, `device_repair_histories`, `repair_ticket_logs`, `repair_ticket_photos`, `customer_messages` |
| **D3** | Repair Quotations | `repair_quotations` |
| **D4** | Parts Inventory | `parts`, `repair_ticket_parts`, `stock_movements`, `suppliers`, `supplier_purchases`, `part_price_histories`, `stock_counts`, `stock_count_items` |
| **D5** | Invoices & Revenues | `invoices`, `invoice_items`, `monthly_revenues` |
| **D6** | Notifications, Warranties & Audit | `warranties`, `warranty_claims`, `system_notifications`, `audit_logs` |

---

## How to Read This Diagram

1. **Follow the process numbers `1.0` through `5.0`** to trace data moving sequentially through the repair shop lifecycle: intake → diagnosis → estimation & approval → repair & parts usage → post-repair payment & release.
2. **Observe Process `6.0` (Monitor Shop Operations):** Data flows **only out** of data stores `D1`–`D6` into Process `6.0` and out to the **Manager**, clearly illustrating read-only monitoring.
3. **Trace Inventory Data Flows:** Process `3.0` reads part selling prices from `D4` for accurate quotations, Process `4.0` deducts spare parts and records stock movements in `D4`, and Process `6.0` reads stock levels and valuation from `D4` for management reports.
4. **Trace External Notifications:** Processes `3.0`, `4.0`, and `5.0` send outbound email notifications (approval updates, Ready-for-Pickup alerts, low-stock alerts, and payment receipts) to the **External Email Service (SMTP)**.
