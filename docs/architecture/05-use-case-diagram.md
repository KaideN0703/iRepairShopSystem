# 05 — Use Case Diagram

## 1. Overview

This Use Case Diagram maps every actor recognized by **iRepairLink** (`Customer` via public portal + the 5 staff roles in `User::ROLES`) to the actual use cases implemented in `routes/web.php`, Controllers, and Policies.

*(Mermaid renders UML Use Case boundaries cleanly using `flowchart LR` with a system boundary `subgraph` and stadium-shaped use case nodes `(["..."])`.)*

---

## 2. Mermaid Use Case Diagram

```mermaid
flowchart LR
    Customer["Customer"]
    Tech["Technician"]
    Cashier["Cashier"]

    subgraph iRepairLink["iRepairLink System"]
        direction TB

        subgraph PortalUC["Customer Portal"]
            UC1(["Track Repair Status"])
            UC2(["View Stage Photos"])
            UC3(["Send Portal Message"])
        end

        subgraph IntakeDiagUC["Intake & Bench Repair"]
            UC4(["Register Customer & Device"])
            UC5(["Inspect & Diagnose"])
            UC6(["Prepare Quotation"])
            UC7(["Record Approval / Decline"])
            UC8(["Attach Parts & Update Status"])
            UC9(["Upload Photos & Reply"])
        end

        subgraph CounterUC["Billing & Warranty"]
            UC10(["View Payment Queue"])
            UC11(["Collect Payment & Receipt"])
            UC12(["Release Paid Device"])
            UC13(["File Warranty Claim"])
            UC14(["Resolve Warranty Claim"])
        end

        subgraph StockUC["Inventory & Suppliers"]
            UC15(["View Parts Stock"])
            UC16(["Manage Parts & Reorder"])
            UC17(["Manage Suppliers & Purchases"])
        end

        subgraph AdminUC["Monitoring & Admin"]
            UC18(["Monitor Dashboards & Reports"])
            UC19(["View Audit & Notifications"])
            UC20(["Manage Users & Roles"])
            UC21(["Manage Backups & Restore"])
            UC22(["Configure Shop & SMTP"])
            UC23(["Reassign Tech & Add-ons"])
        end
    end

    Manager["Shop Manager"]
    InvStaff["Inventory Staff"]
    Admin["Administrator"]

    Customer --- UC1 & UC2 & UC3
    Tech --- UC4 & UC5 & UC6 & UC7 & UC8 & UC9 & UC13 & UC15
    Cashier --- UC10 & UC11 & UC12
    Manager --- UC18 & UC19
    InvStaff --- UC15 & UC16 & UC17
    Admin --- UC4 & UC5 & UC6 & UC7 & UC8 & UC9 & UC10 & UC11 & UC12 & UC13 & UC14 & UC16 & UC17 & UC18 & UC19 & UC20 & UC21 & UC22 & UC23
```

---

## 3. Use Case Traceability Table

| Use Case | Authorized Actor(s) | Route(s) & Controller Method(s) | Enforcement Gate |
|---|---|---|---|
| **UC-01 – UC-03** | Walk-in Customer (unauthenticated) | `GET /track`, `POST /track/messages`, `GET /repair-photos-view/{photo}` -> `CustomerPortalController`, `RepairTicketController@viewPhoto` | `ticket_number` + `mobile_last4` match |
| **UC-04** | Technician, Administrator | `POST /customers`, `PATCH /customers/{customer}`, `GET /repairs/create`, `POST /repairs`, `POST /repairs/quick` | `CustomerPolicy`, `RepairTicketPolicy::create` |
| **UC-05** | Assigned Technician, Administrator | `PATCH /repairs/{repairTicket}/details` | `RepairTicketPolicy::update` |
| **UC-06 – UC-07** | Assigned Technician, Administrator | `POST /repairs/{repairTicket}/quotations`, `POST /repairs/{repairTicket}/quotations/{quotation}/decision` | `RepairTicketPolicy::manageQuotation` |
| **UC-08 – UC-09** | Assigned Technician, Administrator | `PATCH /repairs/{repairTicket}/status`, `POST/DELETE /repairs/{id}/parts`, `POST/DELETE /repairs/{id}/photos`, `POST /repairs/{id}/notes`, `POST /repairs/{id}/reply`, `POST /repairs/{id}/resend-email` | `RepairTicketPolicy::update` |
| **UC-10 – UC-12** | Cashier, Administrator | `GET /invoices`, `GET /invoices/{invoice}`, `POST /invoices/{invoice}/pay`, `POST /invoices/{invoice}/release`, `POST /invoices/{invoice}/email-receipt` | `InvoicePolicy` (`view`, `recordPayment`, `releaseDevice`) + `isEligibleForPayment/Release` |
| **UC-13** | Technician, Administrator | `GET /warranty`, `POST /warranty/claims` | `WarrantyPolicy::create` |
| **UC-14** | Administrator | `PATCH /warranty/claims/{claim}/toggle` | `WarrantyPolicy::update` |
| **UC-15** | Technician, Shop Manager (read-only), Inventory Staff, Administrator | `GET /parts` | `PartPolicy::viewAny` |
| **UC-16** | Inventory Staff, Administrator | `POST /parts`, `PATCH /parts/{part}`, `DELETE /parts/{part}`, `POST /parts/{part}/stock`, `POST /parts/{part}/reorder`, `POST /scan` (`in`/`out`) | `PartPolicy::create/update/delete` |
| **UC-17** | Inventory Staff, Administrator (Shop Manager read-only) | `GET /suppliers`, `POST /suppliers`, `POST /suppliers/purchases` | `SupplierController` inline role + `hasModuleAccess('Suppliers')` |
| **UC-18 – UC-19** | Shop Manager (read-only), Administrator | `GET /dashboard`, `/repairs`, `/devices`, `/customers`, `/invoices`, `/technicians`, `/reports`, `/reports/export`, `/audit`, `/notifications` | Policies (`viewAny`/`view`) + `hasModuleAccess()` (except `notifications`) |
| **UC-20 – UC-22** | Administrator | `/users*`, `/backups*`, `/settings*` | `UserPolicy`, `AdminController` `hasModuleAccess` |
| **UC-23** | Administrator | `PATCH /repairs/{id}/details` (`technician_id`), `POST/DELETE /invoices/{id}/items` | `RepairTicketService` (`$actor->isAdministrator()`), `InvoicePolicy::modifyItems` |
