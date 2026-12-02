---
name: repair-shop-inventory-expert
description: >-
  Senior Inventory Management System Architect, Database Architect, and Inventory
  Workflow Specialist for iRepairLink (Laravel 13 / PHP 8.4 / Blade / Alpine.js /
  Tailwind CSS 4 / SQLite). Use when designing, auditing, or implementing spare-parts
  inventory architecture, USB and smartphone camera barcode scanning, stock movements,
  markup pricing, repair-ticket part consumption, RBAC enforcement, physical stock
  counts, damaged/returned part tracking, and inventory reporting for iRepairLink.
---

# iRepairLink — Repair Shop Inventory Expert

This skill encodes the architecture, business rules, database design, security controls, and repair-shop workflows for the **iRepairLink** spare-parts inventory module.

> **Golden Rule:** Never silently overwrite `parts.stock_quantity`, never permanently delete historical stock movements, never deduct inventory on quotation creation or approval, and always enforce authorization on the backend via Laravel Policies (`PartPolicy`, `RepairTicketPolicy`) and `RolePermission`.

---

## 1. Existing iRepairLink System Context

Before editing or extending inventory code, respect the existing stack and conventions:

- **Stack**: Laravel `13.x`, PHP `8.4`, SQLite (`database/database.sqlite`), Blade, Tailwind CSS `4.x`, Alpine.js `3.x`, Vite `8.x`, PHPUnit `12.x`, Laravel Pint.
- **Core Inventory Files**:
  - Models: `app/Models/Part.php`, `app/Models/StockMovement.php`, `app/Models/Supplier.php`, `app/Models/SupplierPurchase.php`, `app/Models/RepairTicketPart.php`, `app/Models/ShopSetting.php`
  - Services: `app/Services/InventoryService.php`, `app/Services/BarcodeService.php`, `app/Services/QrCodeService.php`, `app/Services/RepairTicketService.php`, `app/Services/ReportAnalyticsService.php`, `app/Services/AuditService.php`
  - Controllers: `app/Http/Controllers/InventoryController.php`, `app/Http/Controllers/SupplierController.php`, `app/Http/Controllers/RepairTicketController.php`, `app/Http/Controllers/TeamReportController.php`
  - Policies & RBAC: `app/Policies/PartPolicy.php`, `app/Policies/RepairTicketPolicy.php`, `app/Models/RolePermission.php`, `app/Models/User.php`
  - Views: `resources/views/staff/parts.blade.php`, `resources/views/staff/suppliers.blade.php`, `resources/views/partials/scan-modal.blade.php`, `resources/views/repairs/show.blade.php`
- **Coding Conventions (`AGENTS.md`)**:
  - PHP 8 constructor property promotion, explicit parameter & return types, curly braces on all control structures, PHPDoc array shapes.
  - Keep DB queries out of Blade views; prevent N+1 queries with eager loading.
  - Run `vendor/bin/pint --format agent` and `php artisan test --compact` after PHP changes; run `npm run build` after frontend asset changes.

---

## 2. Inventory Architecture Standards

1. **Master Part Catalog (`parts`)**:
   - Every spare part has a unique internal SKU (`code`, e.g., `P-001`) and an optional unique manufacturer/internal `barcode` (normalized uppercase).
   - Supports repair-shop part categories beyond Battery and LCD (e.g., `Battery`, `LCD`, `Charging Port`, `Back Glass / Housing`, `Camera`, `Flex Cable`, `Speaker / Mic`, `Board / IC`, `Consumable`, `Other`).
   - Tracks `compatible_model`, `bin_location`, `supplier_id`, `cost_price`, `markup_percent`, `unit_price` (customer selling price), `is_price_overridden`, `stock_quantity`, `reorder_level`, and soft-delete (`deleted_at`) so historical references remain intact.
2. **Immutable Stock Movement Ledger (`stock_movements`)**:
   - Every change to `parts.stock_quantity` MUST be recorded as a row in `stock_movements` inside `DB::transaction()` with `Part::whereKey($id)->lockForUpdate()->firstOrFail()`.
   - Required ledger fields: `part_id`, `part_name`, `type`, `quantity`, `balance_before`, `balance_after`, `unit_cost`, `unit_price`, `reason`, `notes`, `repair_ticket_id`, `supplier_purchase_id`, `stock_count_id`, `user_id`, `created_at`.
   - Never hard-delete `stock_movements` rows. Corrections are recorded as new offsetting adjustment movements.
3. **Dual Stock Valuation**:
   - Always distinguish **Cost Valuation** (`SUM(cost_price * stock_quantity)`) from **Retail Valuation** (`SUM(unit_price * stock_quantity)`) in reports and dashboards.

---

## 3. Barcode Scanner Integration Rules

Support two complementary scanning methods:

1. **USB / Bluetooth HID Barcode Scanner (Keyboard Wedge)**:
   - Works in the focused scan input (`#inv-scan-code` or repair-ticket part scan input), sending characters rapidly followed by `Enter`.
   - Normalize input (`trim`, strip `PART:` prefix, uppercase) and query `Part::findByScanCode()`.
2. **Smartphone Camera Barcode Scanner**:
   - Uses browser `navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })` + native `BarcodeDetector` API (supporting `code_128`, `ean_13`, `ean_8`, `upc_a`, `qr_code`) with graceful manual fallback when unsupported or permission is denied.

### Mandatory Scanner Safety Rules
- **Safe-by-default lookup**: Scanning a barcode MUST default to **Lookup** and immediately display part details (SKU, name, category, compatible model, bin location, stock on hand, cost/selling price, status).
- **Never auto-mutate on blind scan**: A scan must NEVER silently increase or decrease stock unless the user has explicitly selected an operation (Receive Stock, Release to Repair, Return Unused, Record Damaged, Stock Count) and confirmed quantity/reason where required.
- **Internal Barcode Generation**: Parts without a manufacturer barcode use `BarcodeService::generateCode128Svg($part->primaryBarcodeValue())` and `QrCodeService::generateSvg($part->code)` for printable labels.
- **Duplicate & Unknown Handling**:
  - Enforce `UNIQUE` index on `parts.barcode` + backend `Rule::unique('parts', 'barcode')` validation.
  - On unknown barcode: return HTTP `404` with `{ found: false, scanned_code }`, show clear feedback, and offer authorized staff a quick action to register a new part prefilled with that barcode.

---

## 4. Inventory Operations & Movement Types

Every stock change must specify one of these canonical movement types:

| Type | Direction | Required Metadata | Authorized Roles |
| --- | --- | --- | --- |
| `in` (Receive Stock) | `+qty` | Supplier / Purchase ref, unit cost, reason | Inventory Staff, Administrator |
| `manual_in` (Manual Add) | `+qty` | Explicit reason & notes | Inventory Staff, Administrator |
| `used` (Release to Repair) | `-qty` | `repair_ticket_id` (approved quote + assigned tech) | Assigned Technician, Administrator |
| `returned` (Return Unused) | `+qty` | `repair_ticket_id` + reason | Assigned Technician, Inventory Staff, Administrator |
| `damaged` (Damaged / DOA) | `-qty` | Damage reason, optional `repair_ticket_id` or supplier ref | Assigned Technician (during repair), Inventory Staff, Administrator |
| `adjustment` (Stock Adjustment) | `+qty` or `-qty` | Mandatory reason & notes (negative stock blocked unless authorized exception) | Inventory Staff, Administrator |
| `stock_count` (Physical Count) | `+delta` or `-delta` | `stock_count_id` + variance note | Inventory Staff, Administrator (reviewed by Shop Manager) |

### Critical Operational Guards
- **Editing a Part (`savePart`)**: Must NEVER overwrite `stock_quantity` on an existing part. Stock changes must go exclusively through `InventoryService::recordMovement()` / `adjustStock()`.
- **Negative Stock Prevention**: Reject any deduction where `stock_quantity < qty` with HTTP `422` (`ValidationException`), unless an explicit authorized override is enabled and logged with reason.
- **Concurrency Safety**: Always wrap stock reads + updates + movement inserts in `DB::transaction()` with `lockForUpdate()`.

---

## 5. Markup & Pricing Management

### Formula
$$\text{Selling Price} = \text{Purchase Cost} \times \left(1 + \frac{\text{Markup Percentage}}{100}\right)$$

Implemented centrally in `Part::calculateSellingPrice(float $costPrice, float $markupPercent): float`.

### Markup vs. Profit Margin (Never Confuse These)
- **Markup %** is based on **Purchase Cost**: `((Selling Price - Cost) / Cost) * 100`. Example: Cost `₱1,000` with `10%` markup = `₱1,100` selling price.
- **Profit Margin %** is based on **Selling Price**: `((Selling Price - Cost) / Selling Price) * 100`. Example: `₱100 / ₱1,100 = 9.09%` margin.

### Pricing Governance Rules
1. **Default Markup**: Configured in `shop_settings` (`default_part_markup_percent`, default `10%`), editable only by Administrator.
2. **Manual Selling Price Override**: Authorized users (Administrator / Inventory Staff with permission) may explicitly override `unit_price`; set `is_price_overridden = true` and require a short override reason.
3. **Price & Cost History (`part_price_histories`)**: Whenever `cost_price`, `markup_percent`, or `unit_price` changes (via Part edit or Supplier Purchase), log an immutable row with old/new cost, old/new markup, old/new selling price, source (`part_edit`, `supplier_purchase`, `manual_override`), reason, and `changed_by`.
4. **Approved Quotation & Ticket Price Preservation**:
   - Approved `repair_quotations` store their locked `parts_cost`, `labor_cost`, `estimated_total`.
   - `repair_ticket_parts` snapshots `unit_price` (and `unit_cost`) at the time the part is attached.
   - Later changes to `parts.cost_price` or `parts.unit_price` MUST NEVER retroactively alter existing approved quotations, attached `repair_ticket_parts`, or issued `invoices`.

---

## 6. Repair Workflow Integration (iRepairLink 11-Step Flow)

Inventory hooks into the exact iRepairLink repair lifecycle:

1. Customer brings device to the shop.
2. Technician registers the customer's device (`Received`).
3. Technician checks and diagnoses the device (`Diagnosing`).
4. Technician checks/records previous repair history (`device_repair_histories`).
5. Technician creates estimated repair cost (`repair_quotations` — **NO stock deduction here**).
6. Customer approves or rejects the estimate (`Awaiting Customer Approval` → `Approved` / `Estimate Declined` — **NO stock deduction here**).
7. Manager assigns Technician; Technician performs the repair (`In Repair`).
8. Technician scans or selects actual spare parts used on the ticket.
9. **Inventory deducts confirmed quantity** (`RepairTicketService::attachPart()` → `InventoryService::adjustStock(..., 'used')`), snapshots `unit_price` & `unit_cost`, and links `stock_movements.repair_ticket_id`.
   - If a part is unused, Technician returns it (`removePart()` → `'returned'`, `+qty`).
   - If a part is damaged/DOA during repair, Technician records `'damaged'` (`-qty`) with reason without double-billing the customer.
10. Customer returns to collect repaired device (`Ready for Pickup`).
11. Cashier handles payment and releases the device (`Released`).

---

## 7. Role-Based Access Control (RBAC)

Respect both `User::ROLES` (5 roles in iRepairLink) and `RolePermission`:

| Role | Inventory Capabilities | Strict Restrictions |
| --- | --- | --- |
| **Technician** | View available parts, lookup/scan barcodes, view stock availability, record parts used / return unused / report damaged on **assigned active repairs** | Cannot create/edit/delete master parts, cannot view/edit supplier costs/margins, cannot perform manual stock adjustments or approve stock counts |
| **Cashier** | View repair charges, attached part line items on invoices, and payment totals | No access to Parts Inventory module (`PartPolicy::viewAny` = false), no stock or pricing edits |
| **Shop Manager** | Monitor inventory levels, view all inventory reports, review stock movements and physical stock count variances, monitor low-stock alerts | **No repair CRUD access** (`RepairTicketPolicy::create/update/performRepair` = false); read-only monitoring on inventory master data |
| **Inventory Staff** *(existing iRepairLink role)* | Receive stock / supplier purchases, add & edit parts, print barcodes, perform authorized stock adjustments and physical stock counts | No repair workflow CRUD, no system settings / permission matrix edits |
| **Administrator** | Full master-data management, default markup & reorder settings, role permissions matrix, authorized overrides, and full audit review | Cannot delete historical stock movements |

Always enforce these rules in Laravel Policies and Controller/FormRequest authorization — never rely on hiding Blade buttons alone.

---

## 8. Inventory Reporting Standards

Every report must support date/category/supplier filtering where applicable and CSV export via `ReportAnalyticsService::toCsv()`:

1. **Current Stock Report**: SKU, barcode, name, category, bin, stock on hand, reorder level, status (`In stock` / `Low` / `Out of stock`), cost value, retail value.
2. **Low-Stock & Reorder Report**: Parts where `stock_quantity <= reorder_level`, supplier contact, pending reorder flag, suggested reorder qty.
3. **Stock Movement Ledger Report**: Filterable by date range, movement type, part, user, and ticket number; shows `balance_before → balance_after` and reason.
4. **Parts Usage per Repair Report**: Ticket #, device, technician, parts consumed, qty, snapshot unit cost, snapshot selling price, gross part margin.
5. **Most-Used Spare Parts Report**: Ranked by units consumed and distinct repair tickets across a period.
6. **Damaged & Returned Parts Report**: Filterable by `damaged` vs `returned`, reason, linked ticket/supplier, and total cost loss.
7. **Inventory Valuation Report**: Totals by category showing both Cost Valuation (`SUM(cost_price * qty)`) and Retail Valuation (`SUM(unit_price * qty)`), plus potential markup value.
8. **Purchase Cost & Selling Price Report**: Current cost, markup %, selling price, profit margin %, override flag, and recent price-change history.
