# iRepairLink — Inventory Management Audit (`INVENTORY_AUDIT.md`)

> **Audit Scope:** Read-only architectural, database, workflow, and security review of the existing iRepairLink codebase. No application code was modified during this audit.

---

## 1. Existing System Overview

| Area | Current Implementation |
| --- | --- |
| **Framework & Runtime** | Laravel `13.x`, PHP `8.4`, SQLite (`database/database.sqlite`), PHPUnit `12.5` |
| **Frontend Stack** | Blade templates, Tailwind CSS `4.x`, Alpine.js `3.17`, Vite `8.x` |
| **Auth & RBAC** | Session auth (`AuthController`) + 5 roles in `User::ROLES` (`Administrator`, `Shop Manager`, `Technician`, `Inventory Staff`, `Cashier`) + `role_permissions` matrix + Laravel Policies (`PartPolicy`, `RepairTicketPolicy`, `InvoicePolicy`, etc.) |
| **Inventory Modules** | `InventoryController`, `SupplierController`, `InventoryService`, `BarcodeService`, `QrCodeService`, `ReportAnalyticsService` |
| **Database Tables** | `parts`, `stock_movements`, `suppliers`, `supplier_purchases`, `repair_ticket_parts`, `shop_settings`, `audit_logs`, `system_notifications` |

---

## 2. What Inventory Features Already Exist

1. **Parts Catalog (`parts` table + `Part` model)**
   - Unique auto-generated SKU (`code`, e.g., `P-001`), optional unique `barcode`, `name`, `category`, `compatible_model`, `bin_location`, `supplier_id`, `supplier_name`, `cost_price`, `markup_percent`, `unit_price`, `stock_quantity`, `reorder_level`, `reorder_requested`.
2. **Code 128 Barcode & QR Code Generation**
   - `BarcodeService::generateCode128Svg()` renders scannable 1D Code 128B SVGs.
   - `QrCodeService::generateSvg()` renders QR codes.
   - `Part::findByScanCode()` looks up parts case-insensitively by `PART:<code/barcode>`, `code`, or `barcode`.
   - Printable barcode/QR labels exist in `resources/views/staff/parts.blade.php`.
3. **USB / Keyboard Scanner Workbench**
   - `POST /parts/scan` (`InventoryController::scan`) supports `lookup`, `in`, and `out` modes with live JSON updates and session scan logs.
4. **Basic Markup Pricing (`10%` default)**
   - `shop_settings.default_part_markup_percent` defaults to `10`.
   - `Part::calculateSellingPrice($costPrice, $markupPercent)` computes `cost × (1 + markup / 100)`.
   - Applied both when saving a part (`InventoryService::savePart`) and when recording a linked supplier purchase (`SupplierController::storePurchase`).
5. **Transactional Stock Deduction & Low-Stock Alerts**
   - `InventoryService::adjustStock()` uses `DB::transaction()` and `lockForUpdate()`, rejects negative stock with `ValidationException`, writes to `stock_movements` (`in`, `out`, `used`, `returned`) and `audit_logs`, and fires `LowStockDetected` when `stock_quantity <= reorder_level`.
6. **Repair Ticket Part Attachment (Guarded)**
   - `RepairTicketService::attachPart()` blocks part usage unless the ticket has an approved quotation (`hasApprovedQuotation()`), no pending revision, and an assigned technician (`technician_id !== null`).
   - Snapshots `unit_price` onto `repair_ticket_parts` and syncs the invoice; `removePart()` returns stock via `'returned'`.
7. **Supplier Records & Purchase History**
   - `SupplierController` manages suppliers, purchase history (`supplier_purchases`), and restocking records (`stock_movements` where `type = 'in'`).
8. **Basic Reporting**
   - `ReportAnalyticsService` has an `Inventory` tab (part count, low-stock count, valuation) and a `Best-selling parts` tab, with CSV export.

---

## 3. Identified Problems & Missing Features

### P0 — Data Integrity & Audit Risks

| # | Issue | Location | Impact |
| --- | --- | --- | --- |
| **1** | **Silent stock overwrite on part edit** | `InventoryService::savePart()` (line 79) | Editing a part writes `'stock_quantity' => max(0, (int) ($data['stock_quantity'] ?? 0))` directly without creating a `stock_movements` row, without a reason, and without `lockForUpdate()`. Stock can be silently altered or wiped to `0`. |
| **2** | **Hard deletion of parts** | `InventoryService::deletePart()` (line 184) | Calls `$part->delete()`, nullifying `part_id` on historical `stock_movements`, `repair_ticket_parts`, and `supplier_purchases` instead of soft-deleting/archiving. |
| **3** | **Incomplete stock movement ledger** | `stock_movements` table & `StockMovement` model | Missing `balance_before`, `balance_after`, `reason`, `notes`, `unit_cost`, `unit_price`, and foreign links to `supplier_purchases` or `stock_counts`. Cannot reconstruct historical stock balance or explain why a manual stock-out occurred. |

### P1 — Missing Core Repair-Shop Inventory Workflows

| # | Missing Feature | Current Gap |
| --- | --- | --- |
| **4** | **Smartphone camera barcode scanning** | Only keyboard/USB input exists (`#inv-scan-code`). No camera scanner (`getUserMedia` + `BarcodeDetector` with fallback) on Inventory or Repair Ticket pages. |
| **5** | **Scanner operation safety** | In `parts.blade.php`, if a user switches `scanMode` to `in` or `out` and leaves "Keep scanner ready" checked, subsequent scans immediately mutate stock without per-operation confirmation or reason entry. |
| **6** | **Damaged / DOA parts workflow** | No `damaged` movement type, no damage reason tracking, and no way for a technician or inventory staff to write off a defective/broken part separately from normal usage or supplier return. |
| **7** | **Physical stock count / cycle count** | No workflow to start a physical count, scan/enter counted quantities, review variances (`counted - system`), and post audited `stock_count` adjustment movements. |
| **8** | **Authorized manual selling price override & price history** | `InventoryService::savePart()` always recalculates `unit_price` from `cost_price` + `markup_percent` when `cost_price` is provided; there is no explicit manual override flag/reason and no `part_price_histories` audit table. |
| **9** | **Barcode scanning inside Repair Tickets** | Technicians can scan parts on `/parts` (lookup only), but on `/repairs/{ticket}` they must pick from a dropdown instead of scanning the part barcode to confirm and attach it to the repair. |
| **10** | **Part categories restricted to Battery & LCD** | `Part::CATEGORIES` only allows `'Battery'` and `'LCD'`, forcing charging ports, back glass, cameras, flex cables, ICs, and adhesives to be misclassified as `LCD`. |

### P2 — Reporting, Valuation & RBAC Refinements

| # | Gap | Current State |
| --- | --- | --- |
| **11** | **Inventory valuation uses selling price only** | `Part::inventoryValue()` calculates `unit_price * stock_quantity` (retail value) instead of reporting **Cost Valuation** (`cost_price * stock_quantity`) alongside **Retail Valuation**. |
| **12** | **Missing 6 of 8 required inventory reports** | Only basic Current Stock and Most-Used Parts exist. Missing: Low-Stock & Reorder report, Filterable Stock Movement Ledger, Parts Usage per Repair (with cost/margin), Damaged & Returned Parts report, Dual Cost/Retail Valuation report, and Purchase Cost vs. Selling Price & Margin report. |
| **13** | **Repair ticket part cost snapshot** | `repair_ticket_parts` snapshots `unit_price` (good), but does not snapshot `unit_cost` at the time of use, making historical repair part-profit reporting inaccurate if supplier cost changes later. |
| **14** | **Role clarity across 5 roles** | iRepairLink has `Administrator`, `Shop Manager`, `Technician`, `Inventory Staff`, and `Cashier`. Current policies already block Cashier from inventory and Manager from repair CRUD, which aligns well—but `Inventory Staff` permissions should be explicitly documented alongside the 4 primary roles, and Technicians should be able to report a part damaged during an assigned repair without gaining general inventory edit rights. |
