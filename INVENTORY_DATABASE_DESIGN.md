# iRepairLink — Proposed Inventory Database Design (`INVENTORY_DATABASE_DESIGN.md`)

> **Design Principle:** Extend the existing iRepairLink tables cleanly with minimal, purposeful additions. Do **not** recreate or duplicate `parts`, `suppliers`, `supplier_purchases`, `stock_movements`, `repair_ticket_parts`, or `shop_settings`.

---

## 1. Entity Relationship Diagram

```mermaid
erDiagram
    SUPPLIERS ||--o{ PARTS : supplies
    SUPPLIERS ||--o{ SUPPLIER_PURCHASES : sells
    PARTS ||--o{ SUPPLIER_PURCHASES : restocked_by
    PARTS ||--o{ STOCK_MOVEMENTS : tracks
    PARTS ||--o{ PART_PRICE_HISTORIES : price_history
    PARTS ||--o{ REPAIR_TICKET_PARTS : consumed_in
    PARTS ||--o{ STOCK_COUNT_ITEMS : counted_in
    REPAIR_TICKETS ||--o{ REPAIR_TICKET_PARTS : uses
    REPAIR_TICKETS ||--o{ STOCK_MOVEMENTS : linked_to
    SUPPLIER_PURCHASES ||--o{ STOCK_MOVEMENTS : generates
    STOCK_COUNTS ||--o{ STOCK_COUNT_ITEMS : contains
    STOCK_COUNTS ||--o{ STOCK_MOVEMENTS : reconciles
    USERS ||--o{ STOCK_MOVEMENTS : performed_by
    USERS ||--o{ PART_PRICE_HISTORIES : changed_by
    USERS ||--o{ STOCK_COUNTS : conducted_by
```

---

## 2. Alterations to Existing Tables

### A. `parts` (Existing — Add 3 Columns + Soft Deletes)

| Column | Type | Nullable / Default | Purpose |
| --- | --- | --- | --- |
| *(existing)* `id`, `code` (unique), `barcode` (unique), `name`, `category` (indexed), `compatible_model`, `bin_location`, `supplier_id`, `supplier_name`, `cost_price`, `markup_percent`, `unit_price`, `stock_quantity`, `reorder_level`, `reorder_requested`, `timestamps` | *(unchanged)* | *(unchanged)* | Preserves all existing functionality |
| **NEW** `is_price_overridden` | `boolean` | default `false` | Flags when `unit_price` was manually overridden instead of formula-derived |
| **NEW** `price_override_reason` | `string(255)` | nullable | Audit reason when `is_price_overridden = true` |
| **NEW** `deleted_at` | `timestamp` | nullable (indexed) | Soft deletes (`SoftDeletes`) so archived parts never break historical movements or tickets |

**Expanded `Part::CATEGORIES` (application constant, no schema change needed since `category` is `string(40)`):**
- `Battery`, `LCD`, `Charging Port`, `Back Glass / Housing`, `Camera`, `Flex Cable`, `Speaker / Mic`, `Board / IC`, `Consumable`, `Other`

---

### B. `stock_movements` (Existing — Enrich Audit Ledger)

| Column | Type | Nullable / Default | Purpose |
| --- | --- | --- | --- |
| *(existing)* `id`, `part_id`, `part_name`, `repair_ticket_id`, `ticket_number`, `type`, `quantity`, `supplier_name`, `user_id`, `timestamps` | *(unchanged)* | *(unchanged)* | Preserves existing movement history |
| **NEW** `balance_before` | `unsignedInteger` | nullable | Snapshot of `parts.stock_quantity` right before the movement |
| **NEW** `balance_after` | `unsignedInteger` | nullable | Snapshot of `parts.stock_quantity` right after the movement |
| **NEW** `unit_cost` | `decimal(10,2)` | nullable | Snapshot of supplier purchase cost at movement time |
| **NEW** `unit_price` | `decimal(10,2)` | nullable | Snapshot of customer selling price at movement time |
| **NEW** `reason` | `string(120)` | nullable | Structured reason (e.g., `Supplier Restock`, `Used in Repair`, `DOA / Defective`, `Physical Count Variance`) |
| **NEW** `notes` | `text` | nullable | Optional free-text details from the responsible user |
| **NEW** `supplier_purchase_id` | `foreignId` | nullable, `nullOnDelete` | Links `in` movements directly to `supplier_purchases.id` |
| **NEW** `stock_count_id` | `foreignId` | nullable, `nullOnDelete` | Links `stock_count` variance movements to `stock_counts.id` |

**Indexes to add on `stock_movements`:**
- `index(['part_id', 'created_at'])` — fast per-part movement ledger
- `index(['type', 'created_at'])` — fast damaged/returned/usage reports
- `index('repair_ticket_id')` — fast per-repair part usage queries

**Canonical `type` values:**
`in`, `manual_in`, `out`, `used`, `returned`, `damaged`, `adjustment`, `stock_count`

---

### C. `repair_ticket_parts` (Existing — Add 1 Snapshot Column)

| Column | Type | Nullable / Default | Purpose |
| --- | --- | --- | --- |
| *(existing)* `id`, `repair_ticket_id`, `part_id`, `part_name`, `part_code`, `unit_price`, `quantity`, `timestamps` | *(unchanged)* | *(unchanged)* | Already snapshots `unit_price` |
| **NEW** `unit_cost` | `decimal(10,2)` | default `0` | Snapshots `parts.cost_price` at the time the part is used so historical repair part margins stay accurate even if supplier cost changes later |

---

## 3. New Tables (Minimal & Purposeful)

Only **3 small tables** are needed to cover price history and physical stock counts cleanly:

### A. `part_price_histories`
Tracks every change to supplier cost, markup percentage, or selling price without modifying past repair quotations or invoices.

| Column | Type | Constraints | Purpose |
| --- | --- | --- | --- |
| `id` | `bigIncrements` | PK | Primary key |
| `part_id` | `foreignId` | FK → `parts.id`, `cascadeOnDelete` | Affected part |
| `old_cost_price` | `decimal(10,2)` | default `0` | Previous supplier cost |
| `new_cost_price` | `decimal(10,2)` | default `0` | New supplier cost |
| `old_markup_percent` | `decimal(5,2)` | nullable | Previous markup % |
| `new_markup_percent` | `decimal(5,2)` | nullable | New markup % |
| `old_unit_price` | `decimal(10,2)` | default `0` | Previous selling price |
| `new_unit_price` | `decimal(10,2)` | default `0` | New selling price |
| `is_manual_override` | `boolean` | default `false` | Whether selling price was manually overridden |
| `source` | `string(40)` | indexed | `part_create`, `part_edit`, `supplier_purchase`, `manual_override` |
| `reason` | `string(255)` | nullable | Explanation for price/cost change |
| `changed_by` | `foreignId` | nullable, FK → `users.id`, `nullOnDelete` | Responsible user |
| `created_at` | `timestamp` | indexed | Immutable change timestamp |

*Index:* `index(['part_id', 'created_at'])`

---

### B. `stock_counts`
Header record for a physical inventory count / cycle count session.

| Column | Type | Constraints | Purpose |
| --- | --- | --- | --- |
| `id` | `bigIncrements` | PK | Primary key |
| `reference_number` | `string(40)` | unique | e.g., `SC-2026-0001` |
| `category_scope` | `string(40)` | nullable | `null` = all parts, or specific category |
| `status` | `string(20)` | default `'In Progress'`, indexed | `In Progress`, `Finalized`, `Cancelled` |
| `notes` | `text` | nullable | Count session notes |
| `conducted_by` | `foreignId` | nullable, FK → `users.id`, `nullOnDelete` | Staff conducting count |
| `finalized_by` | `foreignId` | nullable, FK → `users.id`, `nullOnDelete` | Staff who finalized variances |
| `finalized_at` | `timestamp` | nullable | When variance movements were posted |
| `timestamps` | `timestamps` | — | `created_at`, `updated_at` |

---

### C. `stock_count_items`
Line items for each part counted during a `stock_counts` session.

| Column | Type | Constraints | Purpose |
| --- | --- | --- | --- |
| `id` | `bigIncrements` | PK | Primary key |
| `stock_count_id` | `foreignId` | FK → `stock_counts.id`, `cascadeOnDelete` | Parent count session |
| `part_id` | `foreignId` | FK → `parts.id`, `cascadeOnDelete` | Counted part |
| `system_quantity` | `unsignedInteger` | not null | System stock at count snapshot |
| `counted_quantity` | `unsignedInteger` | nullable | Physical quantity counted by staff |
| `variance` | `integer` | default `0` | `counted_quantity - system_quantity` |
| `notes` | `string(255)` | nullable | Variance explanation (e.g., `"2 cracked LCDs found"`) |
| `timestamps` | `timestamps` | — | `created_at`, `updated_at` |

*Unique Constraint:* `unique(['stock_count_id', 'part_id'])`

---

## 4. Database Integrity & Concurrency Rules

1. **Row-level locking**: Every stock mutation runs inside `DB::transaction()` with `Part::query()->whereKey($part->id)->lockForUpdate()->firstOrFail()`.
2. **No negative stock**: Backend rejects `balance_before - quantity < 0` unless an explicit Administrator-authorized override is recorded.
3. **Immutable ledger**: Application exposes **no** update or delete routes/methods for `stock_movements` or `part_price_histories`.
4. **Soft-deleted parts**: Archiving a part sets `deleted_at` so historical joins on `stock_movements`, `repair_ticket_parts`, and `supplier_purchases` never lose their reference.
5. **Preserved quotation & ticket prices**: `repair_quotations` and `repair_ticket_parts` store immutable price/cost snapshots at approval/usage time.
