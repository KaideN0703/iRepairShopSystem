# iRepairLink — Proposed Inventory Workflow (`INVENTORY_WORKFLOW.md`)

This document defines the end-to-end spare-parts inventory workflow for **iRepairLink**, integrating seamlessly with the existing 11-step repair process, supplier purchasing, barcode scanning, markup pricing, and role-based permissions.

---

## 1. End-to-End Inventory & Repair Lifecycle

```mermaid
flowchart TD
    A[Supplier Delivery / Purchase] --> B[Receive Stock<br/>Record Supplier Purchase + Cost + Markup %]
    B --> C[Update Part Cost & Selling Price<br/>Log Price History + Movement: in]
    C --> D[Print / Attach Code 128 & QR Label]

    E[Customer Brings Device] --> F[Technician Registers & Diagnoses Device<br/>Checks Previous Repair History]
    F --> G[Create Repair Quotation<br/>NO Stock Deduction Yet]
    G --> H{Customer Decision}
    H -->|Rejected / Declined| I[Close Ticket<br/>Zero Inventory Impact]
    H -->|Approved| J[Manager Assigns Technician<br/>Status: In Repair]
    J --> K[Technician Scans / Selects Part Used]
    K --> L{Part Outcome}
    L -->|Installed in Device| M[Confirm Qty & Deduct Stock<br/>Movement: used + Snapshot Price & Cost]
    L -->|Unused / Wrong Part| N[Return to Stock<br/>Movement: returned + Restock]
    L -->|Damaged / DOA| O[Record Damaged Part<br/>Movement: damaged + Reason]
    M --> P[Repair Completed -> Ready for Pickup]
    P --> Q[Cashier Collects Payment & Releases Device]
    M --> R{Stock <= Reorder Level?}
    R -->|Yes| S[Trigger Low-Stock Alert<br/>Manager & Inventory Staff Notified]
```

---

## 2. Barcode Scanning Workflow (USB & Smartphone Camera)

Scanning a barcode **never** silently increases or decreases stock. Every scan follows a safe 2-step flow: **Scan → Inspect → Choose & Confirm Operation**.

```mermaid
flowchart LR
    S1[Scan Barcode<br/>USB Keyboard Wedge OR Phone Camera] --> S2[Normalize & Lookup<br/>POST /parts/scan mode=lookup]
    S2 --> S3{Found in Parts?}
    S3 -->|No| S4[Show Unknown Barcode Alert<br/>Authorized Staff: Register New Part<br/>with Barcode Prefilled]
    S3 -->|Yes| S5[Display Part Card Immediately<br/>SKU, Model, Bin, Stock, Price, Status]
    S5 --> S6{Select Authorized Operation}
    S6 -->|View Only| S7[Done — No Stock Change]
    S6 -->|Receive Stock| S8[Enter Qty, Supplier, Cost, Markup -> Confirm]
    S6 -->|Release to Repair| S9[Select Assigned Ticket, Qty -> Confirm]
    S6 -->|Return Unused| S10[Select Ticket, Qty, Reason -> Confirm]
    S6 -->|Record Damaged| S11[Enter Qty, Damage Reason -> Confirm]
    S6 -->|Stock Adjustment| S12[Enter Delta, Mandatory Reason -> Confirm]
    S6 -->|Stock Count| S13[Record Counted Qty in Active Count Session]
```

### Dual Scanning Support
1. **USB Barcode Scanner (Keyboard Wedge)**:
   - Focuses the scan field, reads the rapid keystroke burst + `Enter`, submits lookup immediately, and clears the field for the next scan.
2. **Smartphone Camera Scanner**:
   - Opens an in-page camera viewfinder (`getUserMedia({ video: { facingMode: 'environment' } })`).
   - Uses browser `BarcodeDetector` (`code_128`, `ean_13`, `ean_8`, `upc_a`, `qr_code`) with debounce so the same barcode is not scanned twice in a row.
   - Falls back cleanly to manual code entry if camera access is denied or unsupported.

---

## 3. Core Inventory Operations

### A. Receiving New Stock (Supplier Purchase)
1. Inventory Staff or Administrator opens **Suppliers → Record Purchase** (or scans the part and chooses **Receive Stock**).
2. Enters supplier, purchase date, linked part (or creates a new part), quantity, and total/unit purchase cost.
3. System calculates `unit_cost = total_cost / quantity` and previews the new selling price using `Selling Price = Cost × (1 + Markup % / 100)`.
4. On submit (inside one DB transaction):
   - Creates `supplier_purchases` record.
   - Logs `part_price_histories` if cost, markup, or selling price changed.
   - Updates `parts.cost_price`, `markup_percent`, `unit_price` (unless locked/overridden with intent), and clears `reorder_requested`.
   - Increments `parts.stock_quantity` via `lockForUpdate()` and writes a `stock_movements` row (`type = 'in'`, `balance_before`, `balance_after`, `supplier_purchase_id`, `unit_cost`, `reason`).

### B. Adding Stock Manually (Authorized)
- Used for initial inventory onboarding or non-supplier additions.
- Requires Inventory Staff or Administrator role + mandatory `reason` (e.g., `"Opening stock"`, `"Found in bin B-2"`).
- Recorded as `type = 'manual_in'` with full audit trail. Editing a part's master details (`name`, `bin_location`, `reorder_level`) **never** alters `stock_quantity`.

### C. Releasing Parts for Repairs
1. Only allowed when the repair ticket has an **Approved Quotation**, no pending revision, and an **Assigned Technician**.
2. Technician scans the part barcode (USB or phone camera) or selects the part on `/repairs/{ticket}`.
3. System shows available stock; Technician confirms quantity used.
4. Inside a DB transaction with `lockForUpdate()`:
   - Validates `stock_quantity >= quantity` (prevents negative stock).
   - Deducts `stock_quantity` and creates `stock_movements` (`type = 'used'`, `repair_ticket_id`, `balance_before`, `balance_after`, `unit_cost`, `unit_price`).
   - Creates/updates `repair_ticket_parts` with snapshot `unit_cost` and `unit_price`.
   - Syncs the ticket invoice (preserving approved quotation pricing rules).
   - Fires `LowStockDetected` if `stock_quantity <= reorder_level`.

### D. Returning Unused Parts
- If a part attached to a repair was not used (e.g., customer cancelled or wrong part pulled), Technician or Inventory Staff clicks **Return to Stock** with a short reason.
- System increments `stock_quantity`, logs `stock_movements` (`type = 'returned'`, `repair_ticket_id`, `reason`), removes/reduces `repair_ticket_parts`, and re-syncs the invoice.

### E. Recording Damaged / Defective (DOA) Parts
- **During a repair**: Technician marks a pulled part as `damaged` (e.g., `"Cracked flex on install"`, `"DOA screen — dead touch"`), deducts stock with `type = 'damaged'`, links `repair_ticket_id` for traceability, and does **not** charge the customer for a defective shop part.
- **In storage / receiving**: Inventory Staff or Administrator records `type = 'damaged'` with reason and optional supplier reference (for supplier replacement/RMA tracking).

### F. Stock Adjustments
- Restricted to Inventory Staff and Administrator.
- Requires explicit direction (`+` or `-`), quantity, and mandatory reason + notes.
- Negative stock is blocked by default; any authorized exception must be explicitly permitted by Administrator and logged in both `stock_movements` and `audit_logs`.

### G. Physical Stock Counts (Cycle Counts)
1. Inventory Staff or Administrator starts a **Stock Count Session** (all parts or filtered by category/bin).
2. Staff scans/enters physical counted quantities for each part.
3. System computes `variance = counted_quantity - system_quantity` for each line item.
4. Review summary (Shop Manager can inspect variances); Inventory Staff or Administrator **Finalizes** the count:
   - For every item where `variance != 0`, posts an audited `stock_movements` row (`type = 'stock_count'`, `stock_count_id`, `reason = 'Physical stock count reconciliation'`) inside a single DB transaction.

### H. Low-Stock Monitoring
- Any deduction (`used`, `damaged`, `adjustment`) that brings `stock_quantity <= reorder_level` emits `LowStockDetected`.
- Creates a `system_notifications` entry and flags the part on the Low-Stock dashboard and report until restocked (`type = 'in'`).

---

## 4. Markup & Pricing Workflow

1. **Formula**: `Selling Price = Purchase Cost × (1 + Markup % / 100)`.
   - Example: `₱1,000` cost + `10%` markup = `₱1,100` selling price (`₱100` profit; `9.09%` profit margin).
2. **Default Markup**: `10%` in `shop_settings.default_part_markup_percent` (Administrator-configurable).
3. **Manual Override**: Authorized users can tick **"Override selling price"** and enter a custom selling price + reason; system sets `is_price_overridden = true` and logs the override in `part_price_histories`.
4. **Historical Price Protection**:
   - Existing `repair_quotations`, `repair_ticket_parts`, and `invoices` keep their snapshotted prices permanently—future supplier cost increases never alter past or active approved quotes.

---

## 5. Role Responsibility Matrix

| Capability | Technician | Cashier | Shop Manager | Inventory Staff | Administrator |
| --- | :---: | :---: | :---: | :---: | :---: |
| View available parts & stock status | Yes | No | Yes | Yes | Yes |
| Lookup / scan part barcodes | Yes | No | Yes | Yes | Yes |
| Record parts used / return unused on assigned repair | Yes | No | No | No | Yes |
| Report part damaged during assigned repair | Yes | No | No | No | Yes |
| Add / edit / archive master parts & print labels | No | No | No | Yes | Yes |
| Receive stock & record supplier purchases | No | No | No | Yes | Yes |
| Manual stock adjustments & physical stock counts | No | No | View / Review | Yes | Yes |
| View repair charges & process pickup payment | No | Yes | View | No | Yes |
| View all inventory & movement reports | No | No | Yes | Yes | Yes |
| Configure default markup %, reorder defaults, & RBAC | No | No | No | No | Yes |
| Repair ticket CRUD (create / edit / perform repair) | Yes (assigned) | No | **No** | No | Yes |
