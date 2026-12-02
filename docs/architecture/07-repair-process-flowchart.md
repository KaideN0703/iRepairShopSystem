# 07 — Repair Process Flowchart & State Machine

## 1. Overview

This document shows the **end-to-end Repair Process Flowchart** and the **formal Ticket State Machine** enforced by `RepairTicket`, `RepairTicketService`, and `InvoicePaymentService`.

---

## 2. End-to-End Repair Process Flowchart

```mermaid
flowchart TD
    Start(["Start"]) --> Intake["Walk-In Intake\n& History"]
    Intake --> HasInitQuote{"Initial Estimate?"}

    HasInitQuote -- "No" --> S_PendingDiag["Pending Diagnosis"]
    HasInitQuote -- "Agreed" --> S_InProgressInit["In Progress\n(Approved v1)"]
    HasInitQuote -- "Unconfirmed" --> S_AwaitInit["Awaiting Approval\n(Pending v1)"]

    S_PendingDiag --> Diag["Inspect & Diagnose"]
    Diag --> S_Diagnosing["Diagnosing"]
    S_Diagnosing --> CreateQ1["Prepare Quotation v1"]
    CreateQ1 --> S_Await["Awaiting Approval"]
    S_AwaitInit --> Decision

    S_Await --> Decision{"Customer Approves?"}
    Decision -- "No (Initial)" --> S_Declined["Declined / Closed"] --> ReturnUnrepaired(["Return Device"])
    Decision -- "Yes" --> S_InProgress["In Progress\n& Sync Invoice"]
    S_InProgressInit --> WorkLoop

    S_InProgress --> WorkLoop["Perform Repair\n& Attach Parts"]
    WorkLoop --> NeedParts{"Parts Out of Stock?"}
    NeedParts -- "Yes" --> S_WaitParts["Waiting for Parts"] --> WorkLoop
    NeedParts -- "No" --> AddIssue{"Extra Fault Found?"}

    AddIssue -- "Yes" --> CreateRev["Prepare Revised\nQuotation vN"]
    CreateRev --> RevDecision{"Approves Revision?"}
    RevDecision -- "Yes" --> UpdateApprove["Update Approved Total"] --> WorkLoop
    RevDecision -- "No" --> KeepOriginal["Keep Prior Approved"] --> WorkLoop

    AddIssue -- "No" --> Testing["Testing"]
    Testing --> QAPass{"QA Passed?"}
    QAPass -- "No" --> WorkLoop
    QAPass -- "Yes" --> S_Ready["Ready for Pickup\n& Notify Customer"]

    S_Ready --> CashierPay["Collect Payment\n& Issue Receipt"]
    CashierPay --> CashierRelease["Release Device\n& Capture Signature"]
    CashierRelease --> S_Released["Released\n(Warranty Active)"]
    S_Released --> End(["End"])
```

---

## 3. Formal Repair Ticket State Machine

This `stateDiagram-v2` models the **actual transitions** allowed by `RepairTicketService` and `InvoicePaymentService`.

```mermaid
stateDiagram-v2
    [*] --> PendingDiagnosis : No initial quote
    [*] --> AwaitingApproval : Unconfirmed quote
    [*] --> InProgress : Agreed quote

    state "Pending Diagnosis" as PendingDiagnosis
    state "Diagnosing" as Diagnosing
    state "Awaiting Approval" as AwaitingApproval
    state "In Progress" as InProgress
    state "Waiting for parts" as WaitingForParts
    state "Testing" as Testing
    state "Ready for pickup" as ReadyForPickup
    state "Declined / Closed" as DeclinedClosed
    state "Released" as Released

    PendingDiagnosis --> Diagnosing : Save findings
    PendingDiagnosis --> AwaitingApproval : Create v1
    Diagnosing --> AwaitingApproval : Create v1

    AwaitingApproval --> InProgress : Approved / Keep prior
    AwaitingApproval --> DeclinedClosed : Initial declined

    InProgress --> WaitingForParts : Need parts
    WaitingForParts --> InProgress : Parts ready
    InProgress --> Testing : Start QA
    Testing --> InProgress : QA failed
    InProgress --> AwaitingApproval : Revise quote
    Testing --> AwaitingApproval : Revise quote

    InProgress --> ReadyForPickup : Repair done
    Testing --> ReadyForPickup : QA passed

    ReadyForPickup --> Released : Paid & handed over
    Released --> [*]
    DeclinedClosed --> InProgress : New quote approved
```

---

## 4. State Guards & Legacy Status Mapping

### 4.1 Guard Rules Observed in Code
1. **`APPROVAL_REQUIRED_STATUSES`** (`In Progress`, `Under repair`, `Waiting for parts`, `Testing`, `Ready for pickup`, `Completed`):
   - `RepairTicketService::updateStatus()` blocks entering any of these statuses unless `$ticket->hasApprovedQuotation() && ! $ticket->hasPendingRevision()`.
2. **`Released` Lock:**
   - Technicians and Administrators **cannot** transition to `Released` via `PATCH /repairs/{ticket}/status` (`RepairTicketService::updateStatus()` throws `ValidationException`).
   - Only `InvoicePaymentService::releaseDevice()` (Cashier or Administrator) can mark a ticket `Released`, and only if `status === 'Ready for pickup'`, `hasApprovedQuotation()`, and `invoice->isPaid()`.
   - Once `status === 'Released'`, `RepairTicketPolicy::update()` returns `false` and `RepairTicketService::updateStatus()` rejects all further status changes.

### 4.2 Legacy Status Normalization (`RepairTicket::GROUP_MAP`)
For backward compatibility with seeded/legacy rows, `RepairTicket::statusGroup()` and `PROGRESS_MAP` normalize 12 status strings into 6 canonical groups:

| Stored Status | Canonical Group (`statusGroup()`) | Portal Progress (`progressPercent()`) |
|---|---|---|
| `Pending Diagnosis`, `Received`, `Diagnosing` | `Pending Diagnosis` | 15% (`Diagnosing`: 30%) |
| `Awaiting Approval` | `Awaiting Approval` | 45% |
| `In Progress`, `Under repair`, `Waiting for parts`, `Testing` | `In Progress` | 65% (`Waiting`: 55%, `Testing`: 80%) |
| `Ready for pickup`, `Completed` | `Ready for pickup` | 92% (`Completed`: 95%) |
| `Released` | `Released` | 100% |
| `Declined / Closed` | `Declined / Closed` | 100% |

> **Architectural Observation:** `RepairTicketService::updateStatus()` does not validate step ordering among pre-approval or post-approval statuses (e.g., an approved ticket in `In Progress` can jump straight to `Ready for pickup` skipping `Testing`, or even revert to `Pending Diagnosis` via the dropdown), relying instead on the `APPROVAL_REQUIRED_STATUSES` and `Released` guards.
