# 05. Context Level Diagram (Level 0 DFD) — iRepairLink

## Overview

This Context Level Diagram (Level 0 Data Flow Diagram) represents **iRepairLink** as a single unified system (`0.0 iRepairLink System`) and defines its boundary with all external entities that exchange data with it.

Following standard system architecture and DFD Level 0 conventions:
- **No internal database tables or internal sub-processes** are shown.
- All primary user roles (**Customer**, **Technician**, **Cashier**, **Manager**) are placed outside the system boundary.
- The **External Email Service (SMTP)** is included because iRepairLink actively dispatches automated repair status updates, Ready-for-Pickup alerts, payment receipts, and low-stock notifications via Laravel Mail (`app/Services/EmailService.php`).

---

## Context Level Diagram (Mermaid)

```mermaid
flowchart LR
    classDef entity fill:#F8FAFC,stroke:#0F172A,stroke-width:2px,color:#0F172A
    classDef system fill:#E0F2FE,stroke:#0369A1,stroke-width:3px,color:#0C4A6E
    classDef ext fill:#FEF3C7,stroke:#B45309,stroke-width:2px,color:#78350F

    Customer["Customer"]:::entity
    Technician["Technician"]:::entity
    Cashier["Cashier"]:::entity
    Manager["Manager"]:::entity
    EmailSvc["External Email Service\n(SMTP Mail Server)"]:::ext

    System(("0.0\niRepairLink\nRepair Shop Management\n& Monitoring System")):::system

    Customer -- "Personal & Device Info,\nPrevious Repair History,\nQuotation Decision,\nTracking Ref #, Payment" --> System
    System -- "Unique Repair Ref #,\nDiagnosis & Quotation,\nRepair Status Updates,\nPickup Alerts & Receipt" --> Customer

    Technician -- "Intake & Repair History,\nDiagnosis & Quotation,\nParts Used, Repair Status\n& Ready-for-Pickup Update" --> System
    System -- "Repair Tickets,\nDevice History,\nCustomer Approval Status,\nParts Availability" --> Technician

    Cashier -- "Payment Method & Amount,\nPayment Confirmation,\nRelease Confirmation &\nRecipient Signature" --> System
    System -- "Ready-for-Pickup\nApproved Invoices,\nCalculated Change,\nOfficial Receipt" --> Cashier

    Manager -- "Monitoring & Report\nFilter Requests\n(Read-Only)" --> System
    System -- "Operations Dashboard,\nRepair & Income Reports,\nInventory & Low-Stock Alerts,\nAudit Trail Logs" --> Manager

    System -- "Status Update Emails,\nPickup Notifications,\nPayment Receipt Emails,\nLow-Stock Alerts" --> EmailSvc
    EmailSvc -- "Email Delivery Status /\nFailure Notifications" --> System
```

---

## External Entities & Data Flow Summary

| External Entity | Data Entering iRepairLink (Inputs) | Data Leaving iRepairLink (Outputs) |
| :--- | :--- | :--- |
| **Customer** | Personal and device information, previous repair history, estimate approval or decline, repair reference number lookup, payment and pickup signature | Unique repair reference number (e.g., `RS-2042`), diagnosis and cost quotation, live tracking status, pickup alerts, payment receipt, warranty details |
| **Technician** | Customer and device registration, prior repair history, inspection findings, cost quotations, spare parts consumed, repair progress and completion updates | Active repair tickets, device service history, customer approval/decline status, spare parts inventory availability |
| **Cashier** | Payment method (`Cash`, `GCash`, `Bank transfer`), amount received, payment reference, device release confirmation, recipient signature | Ready-for-Pickup approved invoices, verified total due and change, official payment receipt, release confirmation |
| **Manager** | Dashboard and report filter requests (monitoring access only) | Operations KPIs, repair and technician performance reports, income summaries, inventory valuation and low-stock alerts, audit trail logs |
| **External Email Service (SMTP)** | Email delivery confirmations or failure responses | Outgoing repair status updates, Ready-for-Pickup alerts, payment receipt emails, inquiry notifications, low-stock alerts |

---

## How to Read This Diagram

1. **Central Circle (`0.0 iRepairLink`):** Represents the entire web-based application as one black-box process.
2. **Outer Boxes:** Represent the external people and external services that supply data to or receive information from the system.
3. **Labeled Arrows:** Show the exact direction and content of each data flow crossing the system boundary.
4. **Consistency Rule (DFD Balancing):** Every external entity and data flow shown here is preserved and broken down internally in [06_DATA_FLOW_DIAGRAM.md](file:///home/kaiden/Documents/RepairShopSystem/SYSTEM_ARCHITECTURE_DOCUMENTATION/06_DATA_FLOW_DIAGRAM.md).
