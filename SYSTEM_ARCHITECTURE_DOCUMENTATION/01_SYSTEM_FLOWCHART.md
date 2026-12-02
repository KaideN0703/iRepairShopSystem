# 01. System Flowchart — iRepairLink

## Overview

This System Flowchart illustrates the complete end-to-end operational workflow of **iRepairLink**, from the moment a walk-in customer brings a defective device to the repair shop until the device is either repaired, paid for, and released — or returned unrepaired if the customer declines the estimated cost.

**Key Business Rules Represented:**
- The **Technician** handles device registration, previous repair history intake, inspection, diagnosis, cost estimation, and actual repair.
- The **Customer** reviews the estimated repair cost and decides whether to approve or decline before any repair work starts.
- **No upfront payment:** Payment happens **only after** the device is repaired and marked **Ready for Pickup**.
- The **Cashier** handles payment confirmation (Cash, GCash, or Bank Transfer) and device release.

--

## System Flowchart Diagram (Mermaid)

```mermaid
flowchart TD
    Start(["Start: Walk-in Customer Arrives with Defective Device"])
    Step1["Step 1: Customer Provides Personal and Device Details"]
    Step2["Step 2: Technician Registers Customer and Device in iRepairLink\n(Device Type, Brand/Model, Serial/IMEI, Reported Problem)"]
    Step2b["Technician Asks and Records Previous Repair History\n(Generates Unique Reference Number e.g. RS-2042)"]
    Step3["Step 3: Technician Inspects and Diagnoses Device\n(Records Technical Findings and Recommended Repair)"]
    Step4["Step 4: Technician Prepares Estimated Repair Cost\n(Parts Cost, Labor Cost, Service Fee, Discount)"]
    Step4b["Customer Reviews Diagnosis and Repair Quotation"]
    DecApprove{"Does Customer Approve\nthe Estimated Repair Cost?"}

    NoRecord["Record Customer Decline\n(Status: Estimate Declined — No Repair Charge)"]
    NoReturn["Return Unrepaired Device to Customer"]
    EndDeclined(["End: Device Returned Unrepaired"])

    YesApprove["Record Customer Approval\n(Status: Approved for Repair)"]
    Step5["Step 5: Technician Performs Device Repair\n(Consumes Needed Spare Parts and Updates Progress)"]
    DecComplete{"Is Device Repaired and\nVerified Working?"}
    Step5Hold["Update Status to On Hold / Continue Repair\n(Record Repair Notes or Revised Estimate if Needed)"]
    Step6["Step 6: Technician Marks Repair as Ready for Pickup\n(System Updates Tracking Portal and Sends Email Notification)"]
    Step7a["Step 7: Customer Returns to Shop for Device Pickup"]
    Step7b["Cashier Retrieves Repair Record and Approved Invoice"]
    Step7c["Customer Pays Total Amount Due\n(Cash, GCash, or Bank Transfer)"]
    Step7d["Cashier Records Payment and Issues Receipt"]
    DecPaid{"Is Full Payment\nConfirmed and Recorded?"}
    Step8["Step 8: Cashier Releases Repaired Device to Customer\n(Records Recipient Signature and Generates Warranty)"]
    EndReleased(["End: Repair Completed and Transaction Archived"])

    Start --> Step1
    Step1 --> Step2
    Step2 --> Step2b
    Step2b --> Step3
    Step3 --> Step4
    Step4 --> Step4b
    Step4b --> DecApprove

    DecApprove -- "NO" --> NoRecord
    NoRecord --> NoReturn
    NoReturn --> EndDeclined

    DecApprove -- "YES" --> YesApprove
    YesApprove --> Step5
    Step5 --> DecComplete
    DecComplete -- "NO" --> Step5Hold
    Step5Hold --> Step5
    DecComplete -- "YES" --> Step6
    Step6 --> Step7a
    Step7a --> Step7b
    Step7b --> Step7c
    Step7c --> Step7d
    Step7d --> DecPaid
    DecPaid -- "NO" --> Step7c
    DecPaid -- "YES" --> Step8
    Step8 --> EndReleased
```

---

## Standard Flowchart Symbols Legend

| Symbol Shape | Mermaid Syntax | Meaning |
| :--- | :--- | :--- |
| **Oval / Stadium (Terminator)** | `([...])` | Start or end point of the business process |
| **Rectangle (Process)** | `[...]` | Action or operational step performed by a user or the system |
| **Diamond (Decision)** | `{...}` | Yes/No branching point based on customer approval, repair verification, or payment confirmation |
| **Arrow (Flowline)** | `-->` | Direction and sequence of the workflow |

---

## How to Read This Diagram

1. **Start at the top terminator** when a walk-in customer brings a defective device to the shop.
2. **Follow the sequential intake and diagnosis steps (Steps 1–4):** The Technician registers the customer, device details, and previous repair history, generates a unique repair reference number (e.g., `RS-2042`), inspects the device, and prepares a cost estimate.
3. **Evaluate the Approval Decision Diamond:**
   - Follow the **NO** branch if the customer declines the estimate: the system records the decline with no repair charge, the unrepaired device is returned, and the workflow ends.
   - Follow the **YES** branch if the customer approves the estimate: repair work is authorized.
4. **Follow the Repair and Completion Loop (Steps 5–6):** The Technician repairs the device, records any spare parts used, and verifies functionality. Once verified, the Technician marks the repair **Ready for Pickup**, making the status visible on the Customer Tracking Portal and sending an email pickup notification (when email is configured).
5. **Follow the Pickup, Payment, and Release Phase (Steps 7–8):** When the customer returns, the Cashier retrieves the approved invoice, collects payment (Cash, GCash, or Bank Transfer), confirms full payment in the system, and releases the repaired device. A warranty record is automatically generated upon release.

---

## Transfer Notes for Academic Documentation

- Copy the Mermaid code block above into [Mermaid Live Editor](https://mermaid.live/) or Draw.io (*Arrange → Insert → Advanced → Mermaid*) to export as a high-resolution PNG or SVG for Microsoft Word.
- Note that the current codebase also includes an optional Manager technician-assignment step between Customer Approval and Step 5; see [07_SYSTEM_WORKFLOW_EXPLANATION.md](file:///home/kaiden/Documents/RepairShopSystem/SYSTEM_ARCHITECTURE_DOCUMENTATION/07_SYSTEM_WORKFLOW_EXPLANATION.md) for the implementation alignment note.
