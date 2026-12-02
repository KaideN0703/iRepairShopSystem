# 06 — Activity Diagrams

## 1. Overview

This document presents **4 swimlane Activity Diagrams** representing the core operational workflows verified in `RepairTicketService`, `InvoicePaymentService`, `InventoryService`, and `CustomerPortalService`.

---

## 2. Activity 1: Walk-in Customer & Device Registration + Previous Repair History

*Maps to `CustomerController::store()`, `RepairTicketController::store()`, and `RepairTicketService::registerIntake()`.*

```mermaid
flowchart TD
    Start((Start)) --> OpenIntake["Open Walk-In Intake"]
    OpenIntake --> SearchCust{"Customer Exists?"}

    SearchCust -- "Yes" --> ReuseCust["Reuse & Update Customer"]
    SearchCust -- "No" --> CreateCust["Create Customer"]

    ReuseCust --> LoopDevices["Select / Add Device"]
    CreateCust --> LoopDevices

    LoopDevices --> CheckExistingDev{"Existing Device?"}
    CheckExistingDev -- "Yes" --> ReuseDev["Reuse Device"]
    CheckExistingDev -- "No" --> CreateDev["Create Device"]

    ReuseDev --> PrevHistory["Ask Previous Repair History"]
    CreateDev --> PrevHistory

    PrevHistory --> HistoryBranch{"Repaired Before?"}
    HistoryBranch -- "Yes" --> SaveFullHist["Save History Details"]
    HistoryBranch -- "No / Not Sure" --> SaveMinHist["Save Answer Only"]

    SaveFullHist --> CheckInitEst{"Initial Estimate?"}
    SaveMinHist --> CheckInitEst

    CheckInitEst -- "No" --> TicketPendingDiag["Create Ticket\n(Pending Diagnosis)"]
    CheckInitEst -- "Agreed" --> TicketApprovedInit["Create Ticket (In Progress)\n& Sync Invoice"]
    CheckInitEst -- "Unconfirmed" --> TicketAwaitInit["Create Ticket\n(Awaiting Approval)"]

    TicketPendingDiag & TicketApprovedInit & TicketAwaitInit --> CheckPhoto{"Photo Attached?"}
    CheckPhoto -- "Yes" --> StorePhoto["Save Drop-Off Photo"] --> LogIntake["Write Audit Logs"]
    CheckPhoto -- "No" --> LogIntake

    LogIntake --> MoreDevs{"More Devices?"}
    MoreDevs -- "Yes" --> LoopDevices
    MoreDevs -- "No" --> ShowSlip["Show Ticket & QR Slip"] --> End((End))
```

---

## 3. Activity 2: Device Diagnosis, Versioned Quotation & Approval / Decline

*Maps to `RepairTicketService::updateDetails()`, `createQuotation()`, and `recordQuotationDecision()`.*

```mermaid
flowchart TD
    Start((Start)) --> Inspect["Inspect & Save Diagnosis"]
    Inspect --> AutoDiag["Status -> Diagnosing"]
    AutoDiag --> PrepQuote["Prepare Quotation vN"]

    PrepQuote --> CheckVer{"v2+ Without Reason?"}
    CheckVer -- "Yes" --> RejectRev["Validation Error"] --> PrepQuote
    CheckVer -- "No" --> SaveQuote["Save Quotation (Pending)\nStatus -> Awaiting Approval"]

    SaveQuote --> AskCust["Present Estimate to Customer"]
    AskCust --> CustDecision{"Customer Decision?"}

    CustDecision -- "Approved" --> ApproveQuote["Approve vN & Set\nStatus -> In Progress"]
    ApproveQuote --> SyncInv["Sync Invoice"] --> NotifyApp["Notify Customer"] --> End((End))

    CustDecision -- "Declined" --> CheckPrior{"Prior Approved Quote?"}
    CheckPrior -- "Yes" --> KeepPrior["Restore Prior Approved v(N-1)\nStatus -> In Progress"] --> NotifyApp
    CheckPrior -- "No" --> CloseDeclined["Close Ticket\n(Declined / Closed)"] --> NotifyApp
```

---

## 4. Activity 3: Cashier Counter Payment & Device Release

*Maps to `InvoiceController::recordPayment()`, `InvoiceController::releaseDevice()`, `InvoicePaymentService`, and `HandleRepairStatusUpdated`.*

```mermaid
flowchart TD
    Start((Start)) --> TechReady["Tech Marks Ready for Pickup"]
    TechReady --> SyncInv["Sync Invoice"]
    SyncInv --> Queue["Enter Payment Queue"]
    Queue --> CashierOpen["Cashier Opens Invoice"]
    CashierOpen --> LockInv["Lock Invoice Row"]
    LockInv --> CheckPaid{"Already Paid?"}

    CheckPaid -- "Yes" --> BlockDup["Block Duplicate Payment"] --> EndFail((Stop))
    CheckPaid -- "No" --> CheckElig{"Eligible & Amount Valid?"}

    CheckElig -- "No" --> BlockPay["Reject Payment"] --> EndFail
    CheckElig -- "Yes" --> MarkPaid["Mark Paid & Add Revenue"]

    MarkPaid --> FirePayEv["Log Audit & Email Receipt"]
    FirePayEv --> ReleaseStep["Capture Receiver & Signature"]
    ReleaseStep --> LockRel["Lock & Verify Paid"]
    LockRel --> VerifyRel{"Paid & Ready?"}

    VerifyRel -- "No" --> BlockRel["Block Release"] --> EndFail
    VerifyRel -- "Yes" --> MarkReleased["Set Status -> Released"]

    MarkReleased --> WarrantyActive["Activate Warranty &\nNotify Customer"] --> End((End))
```

---

## 5. Activity 4: Inventory Management & Parts Allocation

*Maps to `InventoryController`, `InventoryService`, `RepairTicketService::attachPart()`, and `RepairTicketService::removePart()`.*

```mermaid
flowchart TD
    Start((Start)) --> Action{"Inventory Action?"}

    Action -- "Add / Edit Part" --> SavePart["Save Part & Supplier"] --> End((End))
    Action -- "Stock In / Out" --> AdjStock["Adjust Stock"]
    Action -- "Attach Part to Ticket" --> CheckQuote{"Approved & In Stock?"}
    CheckQuote -- "No" --> RejectPart["Reject Attachment"] --> End
    CheckQuote -- "Yes" --> DeductPart["Deduct Stock & Link Part"]
    Action -- "Remove Part" --> ReturnPart["Return Stock & Unlink"] --> End

    AdjStock & DeductPart --> UpdateQty["Update Qty & Log Movement"]
    UpdateQty --> LowCheck{"Low Stock?"}
    LowCheck -- "No" --> End
    LowCheck -- "Yes" --> FireLow["Create Alert & Send Email"] --> End
```
