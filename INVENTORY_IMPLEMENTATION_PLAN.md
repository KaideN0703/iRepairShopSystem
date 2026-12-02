# iRepairLink — Inventory Implementation Plan (`INVENTORY_IMPLEMENTATION_PLAN.md`)

> **Status:** Planning & Review Phase. Do not begin Phase 1 until `INVENTORY_AUDIT.md`, `INVENTORY_WORKFLOW.md`, and `INVENTORY_DATABASE_DESIGN.md` are approved.

Each phase is small, testable, backwards-compatible with existing repairs/invoices, and verified with `vendor/bin/pint --format agent`, `npm run build` (when UI changes), and `php artisan test --compact`.

---

## Phase 1: Database Schema & Model Foundations
**Goal:** Add the minimal schema enhancements without breaking existing tables or seeders.

1. Create migration `add_inventory_audit_price_history_and_stock_counts_tables`:
   - Add `is_price_overridden`, `price_override_reason`, and `deleted_at` (`softDeletes`) to `parts`.
   - Add `balance_before`, `balance_after`, `unit_cost`, `unit_price`, `reason`, `notes`, `supplier_purchase_id`, `stock_count_id` + indexes to `stock_movements`.
   - Add `unit_cost` to `repair_ticket_parts`.
   - Create `part_price_histories`, `stock_counts`, and `stock_count_items`.
2. Update models:
   - `Part`: add `SoftDeletes`, expand `Part::CATEGORIES`, add `priceHistories()` relation, add `costInventoryValue()` alongside `retailInventoryValue()`, keep `inventoryValue()` backwards-compatible.
   - `StockMovement`: add fillable/casts for new audit fields and `supplierPurchase()` / `stockCount()` relations.
   - `RepairTicketPart`: add `unit_cost` fillable/cast and `lineCost()` / `lineProfit()` helpers.
   - Create `PartPriceHistory`, `StockCount`, and `StockCountItem` models.
3. **Verification:** Run `php artisan migrate` and confirm all existing tests pass.

---

## Phase 2: Transactional Inventory Service & Integrity Hardening
**Goal:** Eliminate silent stock overwrites, enforce immutable audit trails, and support all movement types.

1. Harden `InventoryService::savePart()`:
   - On **new part creation**: if initial `stock_quantity > 0`, create the part at `0` and record an audited `manual_in` movement (`reason = 'Initial stock'`) inside `DB::transaction()`.
   - On **existing part update**: **never** overwrite `stock_quantity` directly; ignore/reject direct quantity edits and require explicit stock movement endpoints.
   - Support authorized manual selling price override (`is_price_overridden`, `price_override_reason`).
   - Record a `PartPriceHistory` entry whenever `cost_price`, `markup_percent`, or `unit_price` changes.
2. Upgrade `InventoryService::adjustStock()` (or `recordMovement()`):
   - Support all canonical types: `in`, `manual_in`, `out`, `used`, `returned`, `damaged`, `adjustment`, `stock_count`.
   - Always populate `balance_before`, `balance_after`, `unit_cost`, `unit_price`, `reason`, `notes`, and optional `supplier_purchase_id` / `stock_count_id`.
   - Enforce `lockForUpdate()` and prevent negative stock unless an Administrator exception is explicitly passed and audited.
3. Change `InventoryService::deletePart()` to soft-delete (archive) instead of hard-delete.
4. Update `SupplierController::storePurchase()` to pass `supplier_purchase_id`, `unit_cost`, and `reason` to `InventoryService::adjustStock()` and record `PartPriceHistory` when cost/price changes.
5. **Verification:** Feature tests for silent-overwrite prevention, negative-stock rejection, price history logging, soft-delete integrity, and concurrent/transactional safety.

---

## Phase 3: Repair Workflow & RBAC Alignment
**Goal:** Connect barcode scanning, damaged-part reporting, and cost snapshotting directly into the repair workflow while strictly enforcing roles.

1. Update `RepairTicketService::attachPart()`:
   - Snapshot `unit_cost => $part->cost_price` alongside `unit_price => $part->unit_price` on `repair_ticket_parts`.
   - Confirm no stock is ever deducted during quotation creation or approval.
2. Add `RepairTicketService::reportDamagedPart()`:
   - Allows the assigned Technician (or Administrator) on an active approved repair to record a `damaged` movement (`-qty`, mandatory reason, linked `repair_ticket_id`) without billing the customer.
3. Add barcode scan lookup inside `/repairs/{ticket}` (Alpine + existing `POST /parts/scan` in `lookup` mode) so Technicians can scan a part via USB scanner or phone camera, inspect stock/details, and click **Confirm Part Used**.
4. Audit & tighten `PartPolicy`, `RepairTicketPolicy`, and `SupplierController` authorization checks:
   - Verify Technician (view/scan + assigned repair usage/return/damaged), Cashier (no inventory access), Shop Manager (read-only inventory + reports + no repair CRUD), Inventory Staff (receiving/catalog/adjustments/counts), Administrator (settings/RBAC/overrides).
5. **Verification:** Feature tests covering every role's allow/deny matrix and repair part snapshot preservation after later part price changes.

---

## Phase 4: Safe Dual-Mode Barcode Scanner (USB + Smartphone Camera)
**Goal:** Make barcode scanning safe-by-default and usable on both desktop (USB) and mobile (camera).

1. Update `resources/views/staff/parts.blade.php` and `resources/js/app.js`:
   - Default every scan to **Lookup** (read-only) so scanning immediately shows part details without mutating stock.
   - Present explicit operation buttons on the scanned part card (**Receive Stock**, **Manual Add**, **Record Damaged**, **Adjust Stock**, **Print Label**) with quantity + mandatory reason fields.
   - Add a **Camera Scan** button using `navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })` + `BarcodeDetector` API (with graceful fallback message if unsupported).
   - On unknown barcode (`404`), show a clear notice and a **"Register new part with this barcode"** shortcut for authorized staff.
2. **Verification:** Build assets (`npm run build`), run `avoid-ai-design` scan, and test scan lookup, unknown barcode handling, and duplicate barcode validation.

---

## Phase 5: Physical Stock Counts (Cycle Counts)
**Goal:** Enable structured physical stock audits with variance review.

1. Add `StockCountService` and routes/controller actions under `/parts/stock-counts`:
   - Start count session (all parts or by category).
   - Enter/scan counted quantities per part.
   - Preview variances (`counted - system`) for Shop Manager / Inventory Staff review.
   - Finalize count in a single DB transaction, creating `stock_count` movements for every non-zero variance.
2. Add a clean **Stock Counts** tab/drawer in `resources/views/staff/parts.blade.php`.
3. **Verification:** Feature tests for starting a count, recording variances, finalizing movements, and blocking non-authorized roles.

---

## Phase 6: Complete Inventory Reporting Suite
**Goal:** Deliver all 8 required inventory reports with filters and CSV export.

Extend `ReportAnalyticsService` and `resources/views/staff/reports.blade.php` (accessible to Shop Manager, Administrator, and Inventory Staff):
1. **Current Stock Report** (SKU, barcode, category, bin, qty, reorder level, status, cost value, retail value)
2. **Low-Stock & Reorder Report** (`stock_quantity <= reorder_level`, supplier contact, reorder status)
3. **Stock Movement Ledger** (filterable by date range, type, part, user, ticket; shows `before → after` & reason)
4. **Parts Usage per Repair** (ticket #, device, technician, parts, qty, cost vs. selling price)
5. **Most-Used Spare Parts** (ranked by units & tickets)
6. **Damaged & Returned Parts Report** (by type, reason, ticket/supplier, cost impact)
7. **Inventory Valuation Report** (Cost Valuation vs. Retail Valuation by category)
8. **Purchase Cost & Selling Price Report** (cost, markup %, selling price, profit margin %, override flag, price history)

**Verification:** Feature tests for all 8 reports + CSV exports, `vendor/bin/pint --format agent`, `npm run build`, and full `php artisan test --compact`.
