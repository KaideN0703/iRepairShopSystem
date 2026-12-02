# 03. Activity Diagram — iRepairLink

## Overview

This UML Activity Diagram models the complete device repair lifecycle across four swimlanes (**Customer**, **Technician**, **System**, and **Cashier**). It clearly separates human and system responsibilities, highlights the customer approval decision branch (including the declined-repair return path), and enforces the core business rule that **payment is processed by the Cashier only after the repair is completed and marked Ready for Pickup**.

---

## UML Activity Diagram (PlantUML)

```plantuml
@startuml
title iRepairLink — Device Repair Process Activity Diagram

skinparam backgroundColor #FFFFFF
skinparam shadowing false
skinparam defaultFontName Arial
skinparam activity {
  BackgroundColor #F8FAFC
  BorderColor #1E293B
  FontColor #0F172A
  DiamondBackgroundColor #FEF3C7
  DiamondBorderColor #B45309
}
skinparam swimlane {
  BorderColor #64748B
  TitleBackgroundColor #E2E8F0
  TitleFontColor #0F172A
}

|Customer|
start
:Bring defective device to repair shop;
:Provide personal, device, and\nprevious repair history details;

|Technician|
:Register customer and device details\n(type, brand/model, serial, reported issue);
:Record previous repair history;

|System|
:Create repair ticket record and\ngenerate unique reference number\n(e.g., RS-2042);

|Technician|
:Inspect and diagnose device;
:Record technical findings and\nrecommended repair;
:Prepare estimated repair cost\n(parts, labor, service fee, discount);

|System|
:Save diagnosis and quotation;
:Set status to "Awaiting Customer Approval"\nand display quote on tracking portal;

|Customer|
:Review diagnosis and\nestimated repair cost;

if (Approve estimated\nrepair cost?) then ([No])
  |Technician|
  :Record customer decline;

  |System|
  :Set status to "Estimate Declined"\n(no repair charge);

  |Technician|
  :Return unrepaired device\nto customer;

  |Customer|
  :Receive unrepaired device;
  stop
else ([Yes])
  |Technician|
  :Record customer approval\n(or Customer approves via portal);

  |System|
  :Update quotation status to "Approved"\nand prepare unpaid invoice record;

  |Technician|
  :Perform device repair;
  :Record spare parts used and\nupdate repair progress status;

  |System|
  :Deduct consumed parts from inventory\nand log stock movement;

  |Technician|
  :Test and verify repaired device;
  :Record work performed and mark\nstatus as "Ready for Pickup";

  |System|
  :Sync final approved invoice into\nCashier payment queue;
  :Update Customer Tracking Portal and\nsend pickup email notification;

  |Customer|
  :Track repair status / receive\npickup notification;
  :Return to repair shop for pickup;

  |Cashier|
  :Retrieve repair ticket and\napproved invoice record;
  :Confirm total amount due with customer;

  |Customer|
  :Pay total amount due\n(Cash, GCash, or Bank Transfer);

  |Cashier|
  :Record payment method, amount received,\nand reference number;

  |System|
  :Validate full payment, calculate change,\nmark invoice "Paid", and update revenue;
  :Send/generate payment receipt;

  |Cashier|
  :Confirm payment is recorded;
  :Release repaired device and capture\nrecipient name and signature;

  |System|
  :Update status to "Released",\ncreate warranty record, and log audit trail;

  |Customer|
  :Receive repaired device and receipt;
  stop
endif

@enduml
```

---

## UML Activity Symbols Legend

| Symbol | PlantUML Syntax | Meaning |
| :--- | :--- | :--- |
| **Filled Circle (Initial Node)** | `start` | Starting point of the workflow |
| **Bullseye Circle (Activity Final Node)** | `stop` | Completion point (either device returned unrepaired or repaired device released) |
| **Rounded Rectangle (Action)** | `:Action text;` | Discrete step performed by the actor or system |
| **Diamond (Decision Node)** | `if (...) then ([Yes]) ... else ([No])` | Conditional branching with explicit guard labels `[Yes]` and `[No]` |
| **Vertical Swimlanes** | `\|Role\|` | Partitions responsibilities across Customer, Technician, System, and Cashier |

---

## How to Read This Diagram

1. **Read top-to-bottom across the four swimlanes.** Each column shows exactly who performs each action at any point in the process.
2. **Intake and Diagnosis (Customer → Technician → System):** The Customer drops off the device and provides details. The Technician registers the device and previous repair history, the System generates the unique ticket reference number, and the Technician diagnoses the issue and prepares a quotation.
3. **Approval Decision (`[No]` vs. `[Yes]`):**
   - On the **`[No]`** branch, the decline is recorded with zero repair charge and the unrepaired device is returned to the Customer, terminating the activity.
   - On the **`[Yes]`** branch, the Technician performs the repair while the System deducts consumed spare parts from inventory, updates tracking status, and triggers the pickup notification once marked **Ready for Pickup**.
4. **Post-Repair Payment and Handover (Customer → Cashier → System):** Only after the device is **Ready for Pickup** does the Cashier enter the flow to confirm the approved total, record payment (Cash, GCash, or Bank Transfer), release the repaired device, and let the System mark the ticket **Released** and generate the warranty record.

---

## Rendering Instructions for Documentation

- Paste the PlantUML code block into [PlantUML Web Server](https://www.plantuml.com/plantuml/uml/) or render it in VS Code using the *PlantUML* extension, then export as PNG or SVG for your capstone manuscript.
