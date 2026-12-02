# 08 — Sequence Diagrams for Key Workflows

## 1. Workflow A: Staff Authentication & Login Audit

```mermaid
sequenceDiagram
    actor Staff
    participant Auth as AuthController
    participant Guard as Auth Guard
    participant DB
    participant Listener as LoginListener

    Staff->>Auth: POST /login (credentials)
    Auth->>Guard: Auth::attempt(is_active=true)
    Guard->>DB: Verify user & password
    alt Valid & Active
        Guard->>DB: Store session
        Guard-->>Listener: Login event
        Listener->>DB: Insert audit_log ('login')
        Auth-->>Staff: Regenerate session -> /dashboard
    else Invalid / Inactive
        Auth-->>Staff: Redirect back with error
    end
```

---

## 2. Workflow B: Walk-in Intake, Device Registration & Previous Repair History

```mermaid
sequenceDiagram
    actor Tech as Technician
    participant Ctrl as RepairTicketController
    participant Svc as RepairTicketService
    participant InvSvc as InvoicePaymentService
    participant DB
    participant FS as Storage

    Tech->>Ctrl: POST /repairs (intake form)
    Ctrl->>Ctrl: Authorize & lock technician_id
    Ctrl->>Svc: registerIntake()
    Svc->>DB: Begin transaction
    Svc->>DB: Reuse or create Customer
    loop Each Device
        Svc->>DB: Reuse or create Device
        Svc->>DB: Create RepairTicket (RS-XXXX)
        Svc->>DB: Create DeviceRepairHistory
        opt Initial Estimate Provided
            Svc->>DB: Create RepairQuotation v1
            opt Agreed
                Svc->>InvSvc: syncInvoiceForTicket()
            end
        end
        opt Photo Uploaded
            Svc->>FS: Save drop-off photo
            Svc->>DB: Upsert RepairTicketPhoto
        end
        Svc->>DB: Write ticket & audit logs
    end
    Svc->>DB: Commit
    Ctrl-->>Tech: Redirect with RS-XXXX & QR
```

---

## 3. Workflow C: Diagnosis, Versioned Quotation & Approval / Decline (Steps 4, 5, 6, 8)

```mermaid
sequenceDiagram
    actor Tech as Technician
    participant Ctrl as RepairTicketController
    participant Svc as RepairTicketService
    participant InvSvc as InvoicePaymentService
    participant List as StatusListener
    participant Mail as Mailer
    participant DB

    Tech->>Ctrl: PATCH /details (diagnosis)
    Ctrl->>Svc: updateDetails()
    Svc->>DB: Save findings -> Diagnosing

    Tech->>Ctrl: POST /quotations (v1 or v2+)
    Ctrl->>Svc: createQuotation()
    Svc->>DB: Save Quotation (Pending) -> Awaiting Approval

    alt Approved
        Tech->>Ctrl: POST /decision (Approved)
        Svc->>DB: Approve quote -> In Progress
        Svc->>InvSvc: syncInvoiceForTicket()
    else Initial Declined
        Tech->>Ctrl: POST /decision (Declined)
        Svc->>DB: Close ticket (Declined / Closed)
    else Revision Declined
        Tech->>Ctrl: POST /decision (Declined)
        Svc->>DB: Restore prior Approved -> In Progress
        Svc->>InvSvc: syncInvoiceForTicket()
    end

    Svc-->>List: RepairStatusUpdated event
    List->>DB: Save SystemNotification
    opt Email Enabled
        List->>Mail: Send RepairStatusUpdatedMail
    end
```

---

## 4. Workflow D: Parts Allocation, Stock Movement & Low-Stock Alert

```mermaid
sequenceDiagram
    actor Tech as Technician
    participant Ctrl as RepairTicketController
    participant Svc as RepairTicketService
    participant Stock as InventoryService
    participant InvSvc as InvoicePaymentService
    participant List as LowStockListener
    participant DB

    Tech->>Ctrl: POST /parts (part_id, qty)
    Ctrl->>Svc: attachPart()
    Svc->>Svc: Check Approved & stock >= qty
    Svc->>DB: Begin transaction
    Svc->>Stock: adjustStock('used', qty)
    Stock->>DB: Decrement stock_quantity
    Stock->>DB: Insert stock_movements & audit_logs
    opt stock <= reorder_level
        Stock-->>List: LowStockDetected event
        List->>DB: Insert Low inventory alert
        List->>List: Send LowStockAlertMail
    end
    Svc->>DB: Upsert repair_ticket_parts
    Svc->>InvSvc: syncInvoiceForTicket()
    Svc->>DB: Commit
    Ctrl-->>Tech: Redirect with status
```

---

## 5. Workflow E: Cashier Counter Payment, Official Receipt & Device Release

```mermaid
sequenceDiagram
    actor Cashier
    participant Ctrl as InvoiceController
    participant Svc as InvoicePaymentService
    participant PayList as PaymentListener
    participant RelList as ReleaseListener
    participant WarSvc as WarrantyService
    participant DB

    Cashier->>Ctrl: POST /invoices/{id}/pay
    Ctrl->>Svc: recordPayment()
    Svc->>DB: Lock Invoice (FOR UPDATE)
    Svc->>Svc: Verify eligible & amount >= due
    Svc->>DB: Mark Paid & add MonthlyRevenue
    Svc-->>PayList: PaymentRecorded event
    PayList->>DB: Insert audit_log
    PayList->>PayList: Send PaymentReceiptMail
    Svc->>DB: Commit
    Ctrl-->>Cashier: Show paid receipt

    Cashier->>Ctrl: POST /invoices/{id}/release
    Ctrl->>Svc: releaseDevice()
    Svc->>DB: Lock Invoice (FOR UPDATE)
    Svc->>Svc: Verify Paid & Ready for pickup
    Svc->>DB: Set ticket status -> Released
    Svc-->>RelList: RepairStatusUpdated event
    RelList->>WarSvc: createForReleasedTicket()
    WarSvc->>DB: Create Warranty
    RelList->>RelList: Send Released email
    Svc->>DB: Commit
    Ctrl-->>Cashier: Confirm device released
```

---

## 6. Workflow F: Public Customer Portal Lookup & Two-Way Messaging

```mermaid
sequenceDiagram
    actor Cust as Customer
    participant Portal as CustomerPortalController
    participant Svc as CustomerPortalService
    participant List as MessageListener
    participant DB
    actor Tech as Technician

    Cust->>Portal: GET /track (ref + last 4)
    Portal->>Svc: lookupTicket()
    Svc->>DB: Match ticket_number & mobile_last4
    alt Found
        Portal-->>Cust: Show progress, photos & messages
    else Not Found
        Portal-->>Cust: Show lookup error
    end

    Cust->>Portal: POST /track/messages
    Portal->>Svc: sendCustomerMessage()
    Svc->>DB: Save message (customer)
    Svc-->>List: CustomerMessageSent event
    List->>DB: Create unread Portal notification
    Portal-->>Cust: Redirect to Messages tab

    Tech->>DB: POST /repairs/{id}/reply
    Tech-->>List: CustomerMessageSent event
    List->>List: Send CustomerReplyMail
```
