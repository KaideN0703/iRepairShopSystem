# Customer Flowchart Documentation

**System:** iRepair Gadget Service Center — Repair Shop Management System  
**Actor:** Customer (`Customer` / Walk-in Client)  
**Document:** Customer Experience & Interaction Flowchart  
**Target Audience:** Academic Panel, User Experience Evaluators, Service Management Analysts

---

## 1. Role Overview & Interaction Touchpoints

The **Customer** interacts with the repair shop system through two distinct channels without requiring an account or password:
1. **Physical Counter Touchpoints:**
   - Drops off the device, describes malfunctions, agrees to diagnostic intake or upfront estimates, and receives a printed receipt slip containing a tracking reference number (e.g., `RS-2041`), the registered mobile last four digits (`mobile_last4`), and a Customer Portal QR code.
   - Visits the counter upon receiving a pickup alert, inspects the repaired device, reviews the itemized invoice, tenders payment (`Cash`, `GCash`, or `Bank transfer`), signs the digital release form, and receives an active warranty slip along with automated and printed receipts.
2. **Mobile-First Public Tracking Portal (`/track`):**
   - Accesses live repair telemetry by entering their ticket reference number and the last four digits of their mobile phone number (`mobile_last4`).
   - Views progress metrics (`10%` to `100%`), plain-language diagnosis explanations, current repair quotations, before/during/after repair photographs (with lightbox viewer), and an interactive messaging thread.
   - Sends real-time messages and image attachments directly to shop technicians and receives automated email alerts when staff reply or advance ticket status.

---

## 2. Visual Flowchart (Mermaid)

```mermaid
%%{init: {"theme": "base", "themeVariables": {"background": "#ffffff", "primaryColor": "#ffffff", "primaryTextColor": "#000000", "primaryBorderColor": "#000000", "lineColor": "#000000", "secondaryColor": "#ffffff", "tertiaryColor": "#ffffff", "clusterBkg": "#ffffff", "clusterBorder": "#000000", "edgeLabelBackground": "#ffffff", "fontFamily": "Arial, Helvetica, sans-serif", "fontSize": "13px"}, "flowchart": {"curve": "linear", "nodeSpacing": 30, "rankSpacing": 38, "padding": 10, "htmlLabels": true}}}%%
flowchart TD
    S(["Start"]) --> A1[/"Bring faulty device to shop counter;<br>provide contact info and problem details"/]
    A1 --> A2{"Initial estimate<br>quoted at intake?"}
    A2 -->|Yes| A3{"Agree to initial<br>repair estimate?"}
    A3 -->|No| A4{"Proceed with diagnostic<br>intake without upfront<br>estimate?"}
    A4 -->|No| END_C(["End"])
    A4 -->|Yes| A6
    A3 -->|Yes| A5["Confirm estimate agreement<br>with counter staff"]
    A2 -->|No| A6
    A5 --> A6["Counter staff registers repair ticket<br>(status 'Received')"]
    A6 --> A7[/"Receive repair slip with reference RS-XXXX,<br>last 4 mobile digits and Portal QR code"/]

    %% ---------- Public Customer Tracking Portal ----------
    A7 --> P1{"Track repair online<br>on Customer Portal?"}
    P1 -->|Yes| P2[/"Scan QR code or open portal; input<br>reference RS-XXXX and last 4 mobile digits"/]
    P2 --> P3{"Ticket found and<br>digits match?"}
    P3 -->|No| P4[/"Display 'could not find repair' error"/]
    P4 --> P2
    P3 -->|Yes| P5[/"View Progress (status, percent, findings,<br>quotation), Photos and Messages tabs"/]
    P5 --> P6{"Send a message or<br>photo to the shop?"}
    P6 -->|Yes| P7[/"Input message text (or quick template)<br>and optional photo attachment"/]
    P7 --> P8{"Message text or<br>photo provided?"}
    P8 -->|No| P9[/"Display 'write a message or attach<br>a photo' alert"/]
    P9 --> P7
    P8 -->|Yes| P10["Save customer message and notify<br>shop staff in workspace"]
    P10 --> P11[/"Display 'message sent' confirmation"/]
    P11 --> R1
    P6 -->|No| R1
    P1 -->|No| R1

    %% ---------- Pickup Notification and Counter Payment ----------
    R1{"Is repair status<br>'Ready for pickup'?"}
    R1 -->|No| R2[/"Wait for repair progress or email<br>updates from the shop"/]
    R2 --> P1
    R1 -->|Yes| R3[/"Receive Ready-for-Pickup alert<br>(portal status and email if on file)"/]
    R3 --> C1[/"Visit shop counter and review<br>itemized repair invoice"/]
    C1 --> C2[/"Pay total balance at counter via<br>Cash, GCash or Bank transfer"/]
    C2 --> C3[/"Receive change (if cash), printed<br>official receipt and email receipt"/]
    C3 --> C4[/"Sign release form at counter<br>(typed full name or drawn signature)"/]
    C4 --> C5[/"Claim repaired device ('Released') with<br>active post-release warranty"/]

    %% ---------- Post-Release Warranty ----------
    C5 --> W1{"Recurring repair issue<br>after pickup?"}
    W1 -->|No| END_C
    W1 -->|Yes| W2[/"Return device to shop counter<br>for warranty check"/]
    W2 --> W3{"Is warranty still<br>within active period?"}
    W3 -->|No| W4[/"Display notice: warranty has expired"/]
    W4 --> END_C
    W3 -->|Yes| W5["Staff files warranty claim (WC-XXX)<br>and services covered repair"]
    W5 --> END_C

    classDef default fill:#ffffff,stroke:#000000,stroke-width:1.2px,color:#000000;
```

---

## 3. Step-by-Step Workflow Walkthrough

1. **Intake & Receipt of Claim Slip:** The customer presents the malfunctioning device at the service desk. They provide contact details (name, phone number, email, address) and specify the observed problem. If an initial cost estimate is discussed, the customer either approves it or agrees to bench diagnostic evaluation. Once counter staff complete the intake form, the customer receives a printed paper slip showing the assigned reference code (e.g., `RS-2041`), the last four digits of their phone number, and a scannable QR code directing them to `/track`.
2. **Online Portal Access (`CustomerPortalController::show`):**
   - The customer visits `/track` on their smartphone or computer.
   - To access the ticket, they provide their reference code (`RS-XXXX`) and the last four digits of their registered mobile phone number.
   - If authentication matches the database, the portal opens the ticket dashboard. If credentials fail to match, a validation warning is displayed.
3. **Reviewing Telemetry & Photo Evidence:**
   - **Progress Tab:** Displays current stage (`Received` $\rightarrow$ `Diagnosing` $\rightarrow$ `Waiting for parts` $\rightarrow$ `Under repair` $\rightarrow$ `Testing` $\rightarrow$ `Ready for pickup` $\rightarrow$ `Completed` $\rightarrow$ `Released`), calculated percentage completion ($10\%$ to $100\%$), plain-language explanation of findings, and the latest quotation.
   - **Photos Tab:** Displays visual evidence taken by the technician before, during, and after repair. Clicking opens an enlarged lightbox view.
   - **Messages Tab:** Displays a chat history with shop personnel. The customer can type messages, choose one-click quick templates (e.g., *"When will it be ready?"*), or attach photos.
4. **Counter Settlement & Device Release:**
   - When the ticket reaches `'Ready for pickup'`, the customer receives an automated email alert and the portal status updates.
   - The customer visits the shop counter, inspects the repaired device, and reviews the itemized bill (parts used, diagnostic labor, and bench fee).
   - The customer tenders payment over the counter using `Cash`, `GCash`, or `Bank transfer`.
   - Upon payment confirmation, the customer receives an official printed receipt and an email payment receipt.
   - The customer provides a mandatory digital release signature (typed full name or drawn signature pad).
   - The device is handed over in `'Released'` status, initiating warranty coverage for the duration configured in shop settings.
5. **Post-Repair Warranty Claims:**
   - If a recurrent hardware fault arises during the active warranty window, the customer returns to the service desk.
   - Staff verify active coverage and file a warranty claim (`WC-XXX`) for warranty servicing at no additional cost.

---

## 4. Key Inputs, Outputs, and Decisions

| Step / Decision | Type | Inputs / Conditions | Outputs / System Impact |
| :--- | :--- | :--- | :--- |
| **Estimate Agreement Check** | Decision | Upfront estimate entered | Requires customer agreement checkbox; otherwise diagnostic intake |
| **Portal Authentication** | Decision | `ticket_number` + `mobile_last4` | Displays live telemetry or shows 'repair not found' error |
| **Customer Messaging** | Process | Message text, quick template, photo | Creates `CustomerMessage`; sends notification to staff workspace |
| **Pickup Email Notification** | Process | Status = `'Ready for pickup'` | Dispatches email notification via `EmailService` |
| **Counter Payment** | Process | Payment method (`Cash`, `GCash`, `Bank`), amount | Marks invoice `'Paid'`; updates `MonthlyRevenue`; emails payment receipt |
| **Release Signature** | Decision | Customer full name or drawn canvas | Validates signature presence; sets `released_at`; generates `Warranty` |
| **Warranty Claim** | Decision | `Warranty.end_date >= now()` | Creates `WarrantyClaim` (`WC-XXX`); logs claim event on ticket |

---

## 5. Exporting for Academic Papers & Slides

- **High-Resolution PNG (300 DPI):**
  ```bash
  npx -y @mermaid-js/mermaid-cli -i docs/flowcharts/customer-flowchart.mmd -o docs/flowcharts/customer-flowchart.png -b white -s 3
  ```
- **Vector Graphics (SVG):**
  ```bash
  npx -y @mermaid-js/mermaid-cli -i docs/flowcharts/customer-flowchart.mmd -o docs/flowcharts/customer-flowchart.svg -b white
  ```
