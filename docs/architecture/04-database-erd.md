# 04 — Database Architecture & Entity-Relationship Diagram (ERD)

## 1. Database Architecture Overview

The persistence layer is defined across **5 Laravel migration files** totaling **31 database tables**:
- **23 Application Domain Tables** (across `2026_11_07_000001_create_repair_shop_tables.php` and `2026_11_23_000001_add_repair_history_and_quotations_tables.php`, plus `users`)
- **8 Laravel Infrastructure Tables** (`password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`)

### Key Design Characteristics (Verified from Migrations & Models)
- **Surrogate Primary Keys:** All 23 domain tables use `BIGINT UNSIGNED AUTO_INCREMENT` (`$table->id()`).
- **Natural Business Keys (Unique):** `users.email`, `shop_settings.key`, `parts.code` (`P-XXX`), `repair_tickets.ticket_number` (`RS-XXXX`), `invoices.invoice_number` (`INV-XXXX`), `warranties.repair_ticket_id` (1:1), `invoices.repair_ticket_id` (1:1), `warranty_claims.claim_number` (`WC-XXX`), and composite uniques on `(role_permissions.module, role)`, `(monthly_revenues.year, month_number)`, and `(repair_quotations.repair_ticket_id, version)`.
- **Referential Integrity:** Child compositional entities use `cascadeOnDelete()` (e.g., `devices`, `repair_ticket_parts`, `repair_ticket_photos`, `repair_ticket_logs`, `customer_messages`, `device_repair_histories`, `repair_quotations`, `invoice_items`, `warranties`, `warranty_claims`). Historical actor/reference FKs use `nullOnDelete()` (e.g., `technician_id`, `released_by_user_id`, `processed_by_user_id`, `audit_logs.user_id`, `stock_movements.part_id`).
- **Snapshot Denormalization (Intentional):** Tables like `repair_ticket_parts` (`part_name`, `part_code`, `unit_price`), `stock_movements` (`part_name`, `ticket_number`, `supplier_name`), `parts` (`supplier_name`), `supplier_purchases` (`supplier_name`), and `audit_logs` (`actor_name`, `ticket_number`) store point-in-time string/price snapshots so historical invoices and logs remain accurate even if catalog prices or staff records are later edited or deleted.
- **SQLite Foreign Keys:** `config/database.php` enables `foreign_key_constraints => env('DB_FOREIGN_KEYS', true)` for SQLite and `strict => true` for MySQL.

> **Important Schema Drift Note:** The existing legacy documentation in `docs/erd/erd.mmd` and `docs/erd/README.md` predates migration `2026_11_23_000001_add_repair_history_and_quotations_tables.php` and therefore omits `device_repair_histories`, `repair_quotations`, and 6 new FK/workflow columns on `repair_tickets` and `invoices`. The ERD below reflects the **actual current database schema**.

---

## 2. Actual Entity-Relationship Diagram (All 23 Domain Tables)

```mermaid
erDiagram
    USERS {
        bigint id PK
        string name
        string email UK
        string role
        string contact_number
        string specialty
        boolean is_active
        timestamp email_verified_at
        string password
        string remember_token
        timestamp created_at
        timestamp updated_at
    }

    ROLE_PERMISSIONS {
        bigint id PK
        string module
        string role
        boolean is_allowed
        timestamp created_at
        timestamp updated_at
    }

    SHOP_SETTINGS {
        bigint id PK
        string key UK
        text value
        timestamp created_at
        timestamp updated_at
    }

    AUDIT_LOGS {
        bigint id PK
        string category
        bigint user_id FK
        string actor_name
        string ticket_number
        text action_text
        string ip_address
        timestamp created_at
        timestamp updated_at
    }

    DATABASE_BACKUPS {
        bigint id PK
        string name
        string filename
        string destination
        string size_label
        bigint created_by FK
        timestamp created_at
        timestamp updated_at
    }

    CUSTOMERS {
        bigint id PK
        string name
        string mobile
        string mobile_last4
        string email
        string address
        timestamp created_at
        timestamp updated_at
    }

    DEVICES {
        bigint id PK
        bigint customer_id FK
        string type
        string brand_model
        string serial_imei
        string accessories
        timestamp created_at
        timestamp updated_at
    }

    DEVICE_REPAIR_HISTORIES {
        bigint id PK
        bigint device_id FK
        bigint repair_ticket_id FK
        bigint reported_by_user_id FK
        string has_previous_repair
        text previous_problem
        text previous_repair_performed
        string previous_repair_date
        string previous_repair_provider
        string is_same_problem
        text additional_info
        timestamp created_at
        timestamp updated_at
    }

    REPAIR_TICKETS {
        bigint id PK
        string ticket_number UK
        bigint customer_id FK
        bigint device_id FK
        bigint technician_id FK
        text problem_description
        decimal agreed_estimate
        boolean estimate_agreed
        string quotation_status
        decimal approved_amount
        int approved_quotation_version
        string status
        date due_date
        string due_label
        boolean powers_on
        boolean accessories_received
        boolean sim_sd_removed
        boolean backup_offered
        text findings
        text customer_explanation
        text recommended_repair
        text technician_remarks
        decimal labor_cost
        decimal service_fee
        decimal discount
        string signature_name
        longtext signature_svg_path
        timestamp released_at
        bigint released_by_user_id FK
        timestamp created_at
        timestamp updated_at
    }

    REPAIR_QUOTATIONS {
        bigint id PK
        bigint repair_ticket_id FK
        int version
        bigint created_by_user_id FK
        text identified_problem
        text recommended_repair
        text parts_summary
        decimal parts_cost
        decimal labor_cost
        decimal service_fee
        decimal discount
        decimal estimated_total
        text revision_reason
        string approval_status
        timestamp decided_at
        bigint recorded_by_user_id FK
        text decision_notes
        timestamp created_at
        timestamp updated_at
    }

    REPAIR_TICKET_PARTS {
        bigint id PK
        bigint repair_ticket_id FK
        bigint part_id FK
        string part_name
        string part_code
        decimal unit_price
        int quantity
        timestamp created_at
        timestamp updated_at
    }

    REPAIR_TICKET_PHOTOS {
        bigint id PK
        bigint repair_ticket_id FK
        string stage
        string file_path
        string caption
        bigint uploaded_by FK
        timestamp created_at
        timestamp updated_at
    }

    REPAIR_TICKET_LOGS {
        bigint id PK
        bigint repair_ticket_id FK
        bigint user_id FK
        string actor_name
        text event_text
        timestamp created_at
        timestamp updated_at
    }

    CUSTOMER_MESSAGES {
        bigint id PK
        bigint repair_ticket_id FK
        string sender_type
        string sender_name
        text body
        string attachment_path
        boolean is_read
        timestamp created_at
        timestamp updated_at
    }

    SYSTEM_NOTIFICATIONS {
        bigint id PK
        string type
        string channel
        text message
        bigint repair_ticket_id FK
        boolean is_read
        timestamp created_at
        timestamp updated_at
    }

    SUPPLIERS {
        bigint id PK
        string name
        string contact_number
        string parts_supplied
        timestamp created_at
        timestamp updated_at
    }

    PARTS {
        bigint id PK
        string code UK
        string name
        bigint supplier_id FK
        string supplier_name
        decimal unit_price
        int stock_quantity
        int reorder_level
        boolean reorder_requested
        timestamp created_at
        timestamp updated_at
    }

    SUPPLIER_PURCHASES {
        bigint id PK
        bigint supplier_id FK
        string supplier_name
        string part_name
        int quantity
        decimal total_cost
        string purchase_date
        timestamp created_at
        timestamp updated_at
    }

    STOCK_MOVEMENTS {
        bigint id PK
        bigint part_id FK
        string part_name
        bigint repair_ticket_id FK
        string ticket_number
        string type
        int quantity
        string supplier_name
        bigint user_id FK
        timestamp created_at
        timestamp updated_at
    }

    INVOICES {
        bigint id PK
        string invoice_number UK
        bigint repair_ticket_id FK
        bigint customer_id FK
        bigint approved_quotation_id FK
        decimal subtotal
        decimal discount
        decimal total_due
        decimal amount_received
        decimal change_given
        string payment_status
        string payment_method
        string payment_reference
        timestamp issued_at
        timestamp paid_at
        bigint processed_by_user_id FK
        timestamp created_at
        timestamp updated_at
    }

    INVOICE_ITEMS {
        bigint id PK
        bigint invoice_id FK
        bigint repair_ticket_part_id FK
        string item_type
        string description
        string subtitle
        int quantity
        decimal unit_price
        decimal amount
        timestamp created_at
        timestamp updated_at
    }

    MONTHLY_REVENUES {
        bigint id PK
        smallint year
        tinyint month_number
        string month_short
        decimal amount
        timestamp created_at
        timestamp updated_at
    }

    WARRANTIES {
        bigint id PK
        bigint repair_ticket_id FK
        bigint customer_id FK
        string parts_covered
        date starts_at
        date expires_at
        timestamp created_at
        timestamp updated_at
    }

    WARRANTY_CLAIMS {
        bigint id PK
        string claim_number UK
        bigint warranty_id FK
        bigint repair_ticket_id FK
        bigint customer_id FK
        text issue_description
        string status
        timestamp created_at
        timestamp updated_at
    }

    %% Relationships
    CUSTOMERS ||--o{ DEVICES : "owns"
    CUSTOMERS ||--o{ REPAIR_TICKETS : "submits"
    CUSTOMERS ||--o{ INVOICES : "billed_to"
    CUSTOMERS ||--o{ WARRANTIES : "holds"
    CUSTOMERS ||--o{ WARRANTY_CLAIMS : "files"

    DEVICES ||--o{ REPAIR_TICKETS : "serviced_in"
    DEVICES ||--o{ DEVICE_REPAIR_HISTORIES : "has_prior_history"

    USERS ||--o{ REPAIR_TICKETS : "assigned_technician"
    USERS ||--o{ REPAIR_TICKETS : "released_by"
    USERS ||--o{ DEVICE_REPAIR_HISTORIES : "reported_by"
    USERS ||--o{ REPAIR_QUOTATIONS : "created_by"
    USERS ||--o{ REPAIR_QUOTATIONS : "recorded_decision_by"
    USERS ||--o{ REPAIR_TICKET_PHOTOS : "uploaded_by"
    USERS ||--o{ REPAIR_TICKET_LOGS : "authored_by"
    USERS ||--o{ STOCK_MOVEMENTS : "recorded_by"
    USERS ||--o{ INVOICES : "processed_payment_by"
    USERS ||--o{ AUDIT_LOGS : "performed_by"
    USERS ||--o{ DATABASE_BACKUPS : "created_by"

    REPAIR_TICKETS ||--o| DEVICE_REPAIR_HISTORIES : "intake_history"
    REPAIR_TICKETS ||--o{ REPAIR_QUOTATIONS : "versioned_quotes"
    REPAIR_TICKETS ||--o{ REPAIR_TICKET_PARTS : "uses_parts"
    REPAIR_TICKETS ||--o{ REPAIR_TICKET_PHOTOS : "documents"
    REPAIR_TICKETS ||--o{ REPAIR_TICKET_LOGS : "timeline"
    REPAIR_TICKETS ||--o{ CUSTOMER_MESSAGES : "message_thread"
    REPAIR_TICKETS ||--o{ STOCK_MOVEMENTS : "stock_audit"
    REPAIR_TICKETS ||--o| INVOICES : "billed_via"
    REPAIR_TICKETS ||--o| WARRANTIES : "activates"
    REPAIR_TICKETS ||--o{ WARRANTY_CLAIMS : "claimed_under"
    REPAIR_TICKETS ||--o{ SYSTEM_NOTIFICATIONS : "notifies"

    REPAIR_QUOTATIONS ||--o{ INVOICES : "locks_pricing_for"

    SUPPLIERS ||--o{ PARTS : "supplies"
    SUPPLIERS ||--o{ SUPPLIER_PURCHASES : "fulfills"

    PARTS ||--o{ REPAIR_TICKET_PARTS : "allocated_to"
    PARTS ||--o{ STOCK_MOVEMENTS : "logged_in"

    INVOICES ||--|{ INVOICE_ITEMS : "itemized_into"
    REPAIR_TICKET_PARTS ||--o| INVOICE_ITEMS : "legacy_synced_to"

    WARRANTIES ||--o{ WARRANTY_CLAIMS : "covers"
```

### 2.1 Supporting Laravel Framework Tables (8 Tables)
`users` (above) plus `sessions` (database session driver; `user_id` indexed), `password_reset_tokens` (`email` PK), `cache` (`key` PK), `cache_locks` (`key` PK), `jobs` (`queue` indexed), `job_batches` (`id` PK), `failed_jobs` (`uuid` UK), and `migrations`.

---

## 3. Additions & Updates from `2026_11_23_000001_add_repair_history_and_quotations_tables.php`

### 3.1 `device_repair_histories`
Captures customer-reported previous repair history separately from technical bench diagnosis (`repair_tickets.findings`).
- **Cardinality:** `1:1` per `RepairTicket` (`RepairTicket::previousRepairHistory()` `hasOne`) and `1:N` per `Device` (`Device::repairHistories()` `hasMany`) so returning devices retain historical answers across multiple visits without overwriting prior records.
- **Columns:** `device_id` (FK -> `devices.id` CASCADE), `repair_ticket_id` (FK -> `repair_tickets.id` CASCADE), `reported_by_user_id` (FK -> `users.id` SET NULL), `has_previous_repair` (`yes` | `no` | `not_sure`), `previous_problem`, `previous_repair_performed`, `previous_repair_date`, `previous_repair_provider`, `is_same_problem` (`yes` | `no` | `not_sure` | NULL), `additional_info`.

### 3.2 `repair_quotations`
Stores immutable versioned estimates and customer approval/decline decisions.
- **Unique Constraint:** `UNIQUE(repair_ticket_id, version)` — enforces sequential versioning (`v1`, `v2`, ...).
- **Columns:** `repair_ticket_id` (FK -> `repair_tickets.id` CASCADE), `version`, `created_by_user_id` (FK -> `users.id` SET NULL), `identified_problem`, `recommended_repair`, `parts_summary`, `parts_cost`, `labor_cost`, `service_fee`, `discount`, `estimated_total`, `revision_reason` (mandatory when `version > 1`), `approval_status` (`Pending` | `Approved` | `Declined`, indexed), `decided_at`, `recorded_by_user_id` (FK -> `users.id` SET NULL), `decision_notes`.

### 3.3 Added Columns on `repair_tickets` and `invoices`
- **`repair_tickets`:** `quotation_status` (`Pending` | `Approved` | `Declined`, indexed), `approved_amount` (`decimal(10,2)` nullable), `approved_quotation_version` (`unsignedInteger` nullable), `released_by_user_id` (FK -> `users.id` SET NULL).
- **`invoices`:** `approved_quotation_id` (FK -> `repair_quotations.id` SET NULL), `processed_by_user_id` (FK -> `users.id` SET NULL).

---

## 4. Complete Foreign Key Reference Table (All 36 Foreign Keys)

| # | Table | Column | References | On Delete | Purpose |
|---|---|---|---|---|---|
| 1 | `devices` | `customer_id` | `customers.id` | `CASCADE` | Device owner |
| 2 | `parts` | `supplier_id` | `suppliers.id` | `SET NULL` | Preferred vendor |
| 3 | `supplier_purchases` | `supplier_id` | `suppliers.id` | `SET NULL` | Purchase vendor |
| 4 | `repair_tickets` | `customer_id` | `customers.id` | `CASCADE` | Ticket customer |
| 5 | `repair_tickets` | `device_id` | `devices.id` | `CASCADE` | Target device |
| 6 | `repair_tickets` | `technician_id` | `users.id` | `SET NULL` | Assigned technician |
| 7 | `repair_tickets` | `released_by_user_id` | `users.id` | `SET NULL` | Cashier/Admin who released device |
| 8 | `device_repair_histories` | `device_id` | `devices.id` | `CASCADE` | Device whose history is recorded |
| 9 | `device_repair_histories` | `repair_ticket_id` | `repair_tickets.id` | `CASCADE` | Intake ticket for this history snapshot |
| 10 | `device_repair_histories` | `reported_by_user_id` | `users.id` | `SET NULL` | Staff member who logged intake |
| 11 | `repair_quotations` | `repair_ticket_id` | `repair_tickets.id` | `CASCADE` | Parent repair ticket |
| 12 | `repair_quotations` | `created_by_user_id` | `users.id` | `SET NULL` | Staff who prepared quotation |
| 13 | `repair_quotations` | `recorded_by_user_id` | `users.id` | `SET NULL` | Staff who recorded customer decision |
| 14 | `repair_ticket_parts` | `repair_ticket_id` | `repair_tickets.id` | `CASCADE` | Parent repair ticket |
| 15 | `repair_ticket_parts` | `part_id` | `parts.id` | `SET NULL` | Inventory catalog item |
| 16 | `repair_ticket_photos` | `repair_ticket_id` | `repair_tickets.id` | `CASCADE` | Parent repair ticket |
| 17 | `repair_ticket_photos` | `uploaded_by` | `users.id` | `SET NULL` | Uploading staff member |
| 18 | `repair_ticket_logs` | `repair_ticket_id` | `repair_tickets.id` | `CASCADE` | Parent repair ticket |
| 19 | `repair_ticket_logs` | `user_id` | `users.id` | `SET NULL` | Event actor |
| 20 | `customer_messages` | `repair_ticket_id` | `repair_tickets.id` | `CASCADE` | Ticket message thread |
| 21 | `stock_movements` | `part_id` | `parts.id` | `SET NULL` | Adjusted part |
| 22 | `stock_movements` | `repair_ticket_id` | `repair_tickets.id` | `SET NULL` | Consuming ticket |
| 23 | `stock_movements` | `user_id` | `users.id` | `SET NULL` | Staff executing adjustment |
| 24 | `invoices` | `repair_ticket_id` | `repair_tickets.id` | `CASCADE` | 1:1 repair ticket (`UNIQUE`) |
| 25 | `invoices` | `customer_id` | `customers.id` | `CASCADE` | Billed customer |
| 26 | `invoices` | `approved_quotation_id` | `repair_quotations.id` | `SET NULL` | Pricing-authoritative quotation |
| 27 | `invoices` | `processed_by_user_id` | `users.id` | `SET NULL` | Cashier/Admin who collected payment |
| 28 | `invoice_items` | `invoice_id` | `invoices.id` | `CASCADE` | Parent invoice |
| 29 | `invoice_items` | `repair_ticket_part_id` | `repair_ticket_parts.id` | `CASCADE` | Linked part allocation (when no quotation) |
| 30 | `warranties` | `repair_ticket_id` | `repair_tickets.id` | `CASCADE` | 1:1 released ticket (`UNIQUE`) |
| 31 | `warranties` | `customer_id` | `customers.id` | `CASCADE` | Warranty holder |
| 32 | `warranty_claims` | `warranty_id` | `warranties.id` | `CASCADE` | Covered warranty |
| 33 | `warranty_claims` | `repair_ticket_id` | `repair_tickets.id` | `CASCADE` | Original repair ticket |
| 34 | `warranty_claims` | `customer_id` | `customers.id` | `CASCADE` | Claiming customer |
| 35 | `system_notifications` | `repair_ticket_id` | `repair_tickets.id` | `SET NULL` | Related ticket (nullable) |
| 36 | `audit_logs` | `user_id` | `users.id` | `SET NULL` | Authenticated actor |
| 37 | `database_backups` | `created_by` | `users.id` | `SET NULL` | Initiating admin/user |

*(Note: 37 total database foreign keys across the two repair shop migrations.)*

---

## 5. Current Implementation vs. Proposed Improvements (Database)

| Observation | Current Implementation | Proposed Improvement |
|---|---|---|
| **SQL Export Command Out of Sync** | `app/Console/Commands/ExportMysqlSql.php` hardcodes only 4 migrations and **omits** `2026_11_23_000001_add_repair_history_and_quotations_tables.php`. | Update `ExportMysqlSql` to dynamically read `database/migrations/*.php` in sorted order so `database/irepairshopsystem.sql` includes `device_repair_histories` and `repair_quotations`. **Resolved 2026-12-13:** command removed. |
| **Uniqueness on `device_repair_histories.repair_ticket_id`** | Has `foreignId('repair_ticket_id')` without a `UNIQUE` index, even though `RepairTicket::previousRepairHistory()` models it as `hasOne`. | Add a `UNIQUE` index on `device_repair_histories.repair_ticket_id` to enforce the `1:1` ticket-to-intake-history invariant at DB level. |
| **Missing DB Indexes on Frequent Filters** | `customers.mobile`, `customers.email`, `devices.serial_imei`, `audit_logs.ticket_number`, and `stock_movements.type` are not indexed; mobile duplicate checks load all `Customer` rows into PHP. | Store normalized digits (`mobile_normalized`) with an index, index `customers.email`, and perform duplicate lookup in SQL instead of loading all rows into memory. |
| **Legacy vs. New `repair_tickets` Pricing Columns** | `repair_tickets` retains `agreed_estimate`, `estimate_agreed`, `labor_cost`, `service_fee`, and `discount` alongside `approved_amount` and `repair_quotations`. | Treat `repair_quotations` as the single source of truth for pricing and deprecate direct writes to `repair_tickets.labor_cost`/`service_fee`/`discount` once a quotation exists. |
| **Legacy `docs/erd/` Outdated** | `docs/erd/erd.mmd` and `docs/erd/README.md` reflect only the first migration (21 tables) and label the framework Laravel 12. | Refresh or replace `docs/erd/` with this 23-domain-table schema. |
