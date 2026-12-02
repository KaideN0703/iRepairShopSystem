# 04. Use Case Diagram — iRepairLink

## Overview

This UML Use Case Diagram shows how the four primary system actors (**Customer**, **Technician**, **Cashier**, and **Manager**) interact with **iRepairLink** inside its system boundary.

**Role & Permission Rules Enforced:**
- **Customer** tracks repair status using the unique reference number, reviews and approves/declines quotations, exchanges messages/feedback, and pays upon pickup.
- **Technician** handles device registration, previous repair history intake, inspection/diagnosis, cost estimation, repair execution, spare-parts usage, and status updates.
- **Cashier** handles post-repair invoice lookup, payment recording (Cash, GCash, Bank Transfer), receipt issuance, and device release confirmation.
- **Manager** has **monitoring and reporting access only** — the Manager does **not** perform repair operations or access repair management functions.

---

## UML Use Case Diagram (PlantUML)

```plantuml
@startuml
title iRepairLink — UML Use Case Diagram
left to right direction

skinparam backgroundColor #FFFFFF
skinparam shadowing false
skinparam defaultFontName Arial
skinparam packageStyle rectangle
skinparam actorStyle stick
skinparam usecase {
  BackgroundColor #F8FAFC
  BorderColor #1E293B
  FontColor #0F172A
}
skinparam rectangle {
  BorderColor #0F172A
  BackgroundColor #FFFFFF
}

actor "Customer" as Customer
actor "Technician" as Technician
actor "Cashier" as Cashier
actor "Manager" as Manager

rectangle "iRepairLink System" {
  ' Customer-facing use cases
  usecase "Track Repair Status\nby Reference Number" as UC_Track
  usecase "Review & Decide\nRepair Quotation" as UC_DecideQuote
  usecase "Send Repair Messages\n& Submit Rating" as UC_Message
  usecase "Submit Pre-Visit\nOnline Inquiry" as UC_Inquiry

  ' Technician operational use cases
  usecase "Register Customer\n& Device Intake" as UC_Register
  usecase "Record Previous\nRepair History" as UC_PrevHistory
  usecase "Inspect & Diagnose\nDevice" as UC_Diagnose
  usecase "Prepare Repair\nCost Quotation" as UC_Quotation
  usecase "Record Customer\nApproval / Decline" as UC_RecordDecision
  usecase "Perform Repair &\nUpdate Repair Status" as UC_Repair
  usecase "Record Spare Parts\nUsed in Repair" as UC_PartsUsed
  usecase "Upload Device\nCondition Photos" as UC_Photos
  usecase "Mark Device Ready\nfor Pickup" as UC_Ready
  usecase "File Warranty Claim" as UC_Warranty

  ' Cashier billing & handover use cases
  usecase "View Ready-for-Pickup\nInvoices" as UC_ViewInvoices
  usecase "Record Customer Payment\n(Cash / GCash / Bank Transfer)" as UC_Pay
  usecase "Issue & Email\nPayment Receipt" as UC_Receipt
  usecase "Confirm Payment &\nRelease Repaired Device" as UC_Release
  usecase "Capture Recipient\nRelease Signature" as UC_Signature

  ' Manager monitoring-only use cases
  usecase "Monitor Operations\nDashboard" as UC_Dashboard
  usecase "Monitor Repair Queue &\nTechnician Workload" as UC_MonitorRepairs
  usecase "View Business &\nInventory Reports" as UC_Reports
  usecase "Export Report Data\n(CSV)" as UC_ExportCsv
  usecase "Monitor Audit Trail &\nSystem Notifications" as UC_Audit

  ' Include and Extend relationships
  UC_Register ..> UC_PrevHistory : <<include>>
  UC_PartsUsed ..> UC_Repair : <<extend>>
  UC_Photos ..> UC_Repair : <<extend>>
  UC_Pay ..> UC_Receipt : <<include>>
  UC_Release ..> UC_Signature : <<include>>
  UC_ExportCsv ..> UC_Reports : <<extend>>
}

' Customer associations
Customer --> UC_Track
Customer --> UC_DecideQuote
Customer --> UC_Message
Customer --> UC_Inquiry

' Technician associations
Technician --> UC_Register
Technician --> UC_Diagnose
Technician --> UC_Quotation
Technician --> UC_RecordDecision
Technician --> UC_Repair
Technician --> UC_Ready
Technician --> UC_Warranty

' Cashier associations
Cashier --> UC_ViewInvoices
Cashier --> UC_Pay
Cashier --> UC_Release

' Manager associations (Monitoring only)
Manager --> UC_Dashboard
Manager --> UC_MonitorRepairs
Manager --> UC_Reports
Manager --> UC_Audit

@enduml
```

---

## Role-to-Capability Summary Matrix

| Actor | Permitted Capabilities in Documented Business Model | Explicitly Restricted From |
| :--- | :--- | :--- |
| **Customer** | Track repair status via reference number, review & approve/decline quotation, message shop, rate completed service, submit inquiry | Staff login, modifying tickets/prices, viewing other customers' records |
| **Technician** | Register walk-in customers & devices, record previous repair history, diagnose devices, prepare quotations, record approval/decline, perform repairs, log parts used & photos, mark Ready for Pickup, file warranty claims | Processing payments, issuing receipts, releasing devices, managing user roles or system backups |
| **Cashier** | View eligible Ready-for-Pickup approved invoices, record Cash/GCash/Bank Transfer payments, issue/email receipts, confirm payment & release devices with signature | Registering/diagnosing/repairing devices, editing repair prices, managing inventory stock |
| **Manager** | Monitor dashboard KPIs, monitor repair progress & technician workload, view financial/repair/inventory reports, export CSVs, review audit logs and notifications | Creating/editing/diagnosing/performing repairs, processing payments, releasing devices |

---

## Notes on Actual Codebase Roles & Implementation Alignment

During codebase inspection (`app/Models/User.php`, `app/Models/RolePermission.php`, and `app/Policies/`), two important implementation details were observed:

1. **Additional Existing Staff Roles in the Codebase:**
   - **Administrator** — Exists in `User::ROLES` with full access across all 14 modules, including *Users & Roles*, *Role Permission Matrix*, *Shop Settings / SMTP Configuration*, and *Database Backup & Restore*.
   - **Inventory Staff** — Exists in `User::ROLES` to manage *Parts Inventory* (add/edit/delete parts, barcode scanning, stock in/out/damaged adjustments, physical stock counts, markup pricing) and *Suppliers / Supplier Purchases*.
2. **Manager Permission Difference in Current Code:**
   - In the documented business workflow above, the **Manager** is strictly monitoring-only and has **no** repair management use cases.
   - In the current Laravel policy (`app/Policies/RepairTicketPolicy.php`), `Shop Manager` currently holds `assignTechnician`, `cancel`, and `recordCustomerDecision` permissions. This difference is documented in detail in [07_SYSTEM_WORKFLOW_EXPLANATION.md](file:///home/kaiden/Documents/RepairShopSystem/SYSTEM_ARCHITECTURE_DOCUMENTATION/07_SYSTEM_WORKFLOW_EXPLANATION.md) so your thesis team can keep the documentation aligned with your panel's approved role scope.

---

## How to Read This Diagram

- **Stick Figures (Actors):** External users interacting with iRepairLink, positioned outside the rectangular system boundary.
- **Ovals (Use Cases):** Functional goals the system provides inside the `iRepairLink System` boundary.
- **Solid Lines:** Direct interaction between an actor and a use case.
- **`<<include>>` (Dashed Arrow):** Mandatory sub-behavior always executed as part of the base use case (e.g., *Register Customer & Device Intake* always includes *Record Previous Repair History*; *Record Customer Payment* includes *Issue & Email Payment Receipt*).
- **`<<extend>>` (Dashed Arrow):** Optional behavior executed conditionally (e.g., *Record Spare Parts Used in Repair* extends *Perform Repair & Update Repair Status* when replacement parts are required; *Export Report Data (CSV)* extends *View Business & Inventory Reports*).
