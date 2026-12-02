# 02. Entity Relationship Diagram (ERD) — iRepairLink

## Overview

This Entity Relationship Diagram (ERD) documents the **actual relational database schema** of **iRepairLink**, derived directly from the project's Laravel migrations (`database/migrations/`). No entities, attributes, or relationships have been invented.

Because the production schema contains **33 domain tables** across four operational areas, the ERD is presented in two clean, readable views suitable for academic documentation and thesis defense slides:
1. **Core Operational ERD (Repair, Quotation, Billing & Warranty)** — the primary tables driving the walk-in repair lifecycle.
2. **Supporting Modules ERD (Inventory, Suppliers, Online Inquiries & Administration)** — the tables supporting spare-parts tracking, pre-visit inquiries, RBAC, and auditing.

A complete **33-Table Entity & Relationship Reference** is included at the end.

---

## Part A: Core Operational ERD (Repair, Quotation, Billing & Warranty)

```mermaid
erDiagram
    users {
        bigint id PK
        varchar name
        varchar email UK
        varchar role
        varchar contact_number
        varchar specialty
        boolean is_active
    }

    customers {
        bigint id PK
        varchar name
        varchar mobile
        varchar mobile_last4
        varchar email
        varchar address
    }

    devices {
        bigint id PK
        bigint customer_id FK
        varchar type
        varchar brand_model
        varchar serial_imei
        varchar accessories
    }

    repair_tickets {
        bigint id PK
        varchar ticket_number UK
        bigint customer_id FK
        bigint device_id FK
        bigint received_by_user_id FK
        bigint diagnosed_by_user_id FK
        bigint technician_id FK
        bigint completed_by_user_id FK
        bigint released_by_user_id FK
        bigint cancelled_by_user_id FK
        text problem_description
        text findings
        text recommended_repair
        varchar status
        varchar quotation_status
        decimal approved_amount
        decimal labor_cost
        decimal service_fee
        decimal discount
        timestamp released_at
    }

    device_repair_histories {
        bigint id PK
        bigint device_id FK
        bigint repair_ticket_id FK
        bigint reported_by_user_id FK
        varchar has_previous_repair
        text previous_problem
        text previous_repair_performed
        varchar previous_repair_date
        varchar previous_repair_provider
        varchar is_same_problem
    }

    repair_quotations {
        bigint id PK
        bigint repair_ticket_id FK
        bigint created_by_user_id FK
        bigint recorded_by_user_id FK
        int version
        decimal parts_cost
        decimal labor_cost
        decimal service_fee
        decimal discount
        decimal estimated_total
        varchar approval_status
        varchar decision_method
        timestamp decided_at
    }

    repair_assignments {
        bigint id PK
        bigint repair_ticket_id FK
        bigint previous_technician_id FK
        bigint assigned_technician_id FK
        bigint assigned_by_user_id FK
        varchar status
        timestamp assigned_at
        timestamp ended_at
    }

    repair_ticket_parts {
        bigint id PK
        bigint repair_ticket_id FK
        bigint part_id FK
        varchar part_name
        varchar part_code
        decimal unit_cost
        decimal unit_price
        int quantity
    }

    repair_ticket_photos {
        bigint id PK
        bigint repair_ticket_id FK
        bigint uploaded_by FK
        varchar stage
        varchar file_path
        varchar caption
    }

    repair_ticket_logs {
        bigint id PK
        bigint repair_ticket_id FK
        bigint user_id FK
        varchar actor_name
        text event_text
    }

    customer_messages {
        bigint id PK
        bigint repair_ticket_id FK
        varchar sender_type
        varchar sender_name
        text body
        tinyint rating
        boolean is_read
    }

    invoices {
        bigint id PK
        varchar invoice_number UK
        bigint repair_ticket_id UK,FK
        bigint customer_id FK
        bigint approved_quotation_id FK
        bigint processed_by_user_id FK
        decimal subtotal
        decimal discount
        decimal total_due
        decimal amount_received
        decimal change_given
        varchar payment_status
        varchar payment_method
        varchar payment_reference
        timestamp paid_at
    }

    invoice_items {
        bigint id PK
        bigint invoice_id FK
        bigint repair_ticket_part_id FK
        varchar item_type
        varchar description
        int quantity
        decimal unit_price
        decimal amount
    }

    warranties {
        bigint id PK
        bigint repair_ticket_id UK,FK
        bigint customer_id FK
        varchar parts_covered
        date starts_at
        date expires_at
    }

    warranty_claims {
        bigint id PK
        varchar claim_number UK
        bigint warranty_id FK
        bigint repair_ticket_id FK
        bigint customer_id FK
        text issue_description
        varchar status
    }

    customers ||--o{ devices : "owns"
    customers ||--o{ repair_tickets : "submits"
    devices ||--o{ repair_tickets : "undergoes"
    devices ||--o{ device_repair_histories : "has_history"
    users ||--o{ repair_tickets : "receives_diagnoses_repairs_releases"
    repair_tickets ||--o| device_repair_histories : "records_prior_history"
    repair_tickets ||--o{ repair_quotations : "has_versions"
    users ||--o{ repair_quotations : "prepares_or_records"
    repair_tickets ||--o{ repair_assignments : "tracks_assignment"
    users ||--o{ repair_assignments : "assigned_or_assigns"
    repair_tickets ||--o{ repair_ticket_parts : "consumes"
    repair_tickets ||--o{ repair_ticket_photos : "documents"
    repair_tickets ||--o{ repair_ticket_logs : "logs_timeline"
    repair_tickets ||--o{ customer_messages : "has_messages"
    repair_tickets ||--o| invoices : "billed_by"
    customers ||--o{ invoices : "pays"
    repair_quotations ||--o{ invoices : "approves_amount_for"
    users ||--o{ invoices : "processed_by_cashier"
    invoices ||--o{ invoice_items : "itemizes"
    repair_ticket_parts ||--o{ invoice_items : "referenced_by"
    repair_tickets ||--o| warranties : "covered_by"
    customers ||--o{ warranties : "holds"
    warranties ||--o{ warranty_claims : "has_claims"
    repair_tickets ||--o{ warranty_claims : "relates_to"
```

---

## Part B: Supporting Modules ERD (Inventory, Inquiries, Analytics & Administration)

```mermaid
erDiagram
    users {
        bigint id PK
        varchar name
        varchar role
    }

    customers {
        bigint id PK
        varchar name
        varchar mobile
    }

    repair_tickets {
        bigint id PK
        varchar ticket_number UK
        varchar status
    }

    suppliers {
        bigint id PK
        varchar name
        varchar contact_number
        varchar parts_supplied
    }

    parts {
        bigint id PK
        varchar code UK
        varchar barcode UK
        varchar name
        varchar category
        bigint supplier_id FK
        decimal cost_price
        decimal markup_percent
        decimal unit_price
        int stock_quantity
        int reorder_level
        boolean reorder_requested
    }

    supplier_purchases {
        bigint id PK
        bigint supplier_id FK
        bigint part_id FK
        varchar supplier_name
        varchar part_name
        int quantity
        decimal unit_cost
        decimal total_cost
        varchar purchase_date
    }

    stock_movements {
        bigint id PK
        bigint part_id FK
        bigint repair_ticket_id FK
        bigint supplier_purchase_id FK
        bigint stock_count_id FK
        bigint user_id FK
        varchar type
        int quantity
        int balance_before
        int balance_after
    }

    part_price_histories {
        bigint id PK
        bigint part_id FK
        bigint changed_by FK
        decimal old_cost_price
        decimal new_cost_price
        decimal old_unit_price
        decimal new_unit_price
        varchar source
    }

    stock_counts {
        bigint id PK
        varchar reference_number UK
        varchar category_scope
        varchar status
        bigint conducted_by FK
        bigint finalized_by FK
        timestamp finalized_at
    }

    stock_count_items {
        bigint id PK
        bigint stock_count_id FK
        bigint part_id FK
        int system_quantity
        int counted_quantity
        int variance
    }

    inquiries {
        bigint id PK
        varchar reference_number UK
        bigint customer_id FK
        bigint converted_repair_id UK,FK
        varchar customer_name
        varchar customer_email
        varchar device_type
        varchar device_brand
        varchar device_model
        varchar status
    }

    inquiry_messages {
        bigint id PK
        bigint inquiry_id FK
        bigint sender_id FK
        varchar sender_type
        text message
        boolean is_internal_note
    }

    inquiry_message_attachments {
        bigint id PK
        bigint inquiry_message_id FK
        varchar original_filename
        varchar storage_path
        varchar mime_type
    }

    inquiry_read_states {
        bigint id PK
        bigint inquiry_id FK
        bigint user_id FK
        varchar participant_type
        timestamp last_read_at
    }

    inquiry_status_histories {
        bigint id PK
        bigint inquiry_id FK
        bigint changed_by FK
        varchar previous_status
        varchar new_status
    }

    system_notifications {
        bigint id PK
        bigint repair_ticket_id FK
        varchar type
        varchar channel
        text message
        boolean is_read
    }

    audit_logs {
        bigint id PK
        bigint user_id FK
        varchar category
        varchar actor_name
        varchar ticket_number
        text action_text
    }

    database_backups {
        bigint id PK
        bigint created_by FK
        varchar name
        varchar filename
        varchar destination
    }

    monthly_revenues {
        bigint id PK
        smallint year
        tinyint month_number
        varchar month_short
        decimal amount
    }

    role_permissions {
        bigint id PK
        varchar module
        varchar role
        boolean is_allowed
    }

    shop_settings {
        bigint id PK
        varchar key UK
        text value
    }

    suppliers ||--o{ parts : "supplies"
    suppliers ||--o{ supplier_purchases : "billed_for"
    parts ||--o{ supplier_purchases : "restocked_via"
    parts ||--o{ stock_movements : "logs_movement"
    repair_tickets ||--o{ stock_movements : "consumes_or_returns"
    supplier_purchases ||--o{ stock_movements : "generates"
    stock_counts ||--o{ stock_movements : "adjusts"
    users ||--o{ stock_movements : "recorded_by"
    parts ||--o{ part_price_histories : "tracks_price_change"
    users ||--o{ part_price_histories : "changed_by"
    stock_counts ||--o{ stock_count_items : "contains"
    parts ||--o{ stock_count_items : "counted_in"
    users ||--o{ stock_counts : "conducts_or_finalizes"
    customers ||--o{ inquiries : "submits"
    repair_tickets ||--o| inquiries : "converted_from"
    inquiries ||--o{ inquiry_messages : "contains"
    users ||--o{ inquiry_messages : "replies_to"
    inquiry_messages ||--o{ inquiry_message_attachments : "has_files"
    inquiries ||--o{ inquiry_read_states : "tracks_reads"
    users ||--o{ inquiry_read_states : "reads"
    inquiries ||--o{ inquiry_status_histories : "logs_status"
    users ||--o{ inquiry_status_histories : "changed_by"
    repair_tickets ||--o{ system_notifications : "triggers"
    users ||--o{ audit_logs : "performs"
    users ||--o{ database_backups : "creates"
```

---

## Complete Entity & Cardinality Reference (All 33 Application Tables)

| # | Table Name | Primary Key | Foreign Keys | Key Relationships & Cardinality |
| :-: | :--- | :--- | :--- | :--- |
| 1 | `users` | `id` | — | 1:N to `repair_tickets` (via 6 actor columns), `repair_quotations`, `repair_assignments`, `invoices`, `stock_movements`, `audit_logs`, `database_backups` |
| 2 | `customers` | `id` | — | 1:N to `devices`, `repair_tickets`, `invoices`, `warranties`, `warranty_claims`, `inquiries` |
| 3 | `devices` | `id` | `customer_id` | N:1 to `customers`; 1:N to `repair_tickets` and `device_repair_histories` |
| 4 | `repair_tickets` | `id` (`ticket_number` UK) | `customer_id`, `device_id`, `technician_id`, `received_by_user_id`, `diagnosed_by_user_id`, `completed_by_user_id`, `released_by_user_id`, `cancelled_by_user_id` | Central repair entity; 1:1 (0..1) to `invoices`, `warranties`, `inquiries`; 1:N to quotations, parts, photos, logs, messages, assignments |
| 5 | `device_repair_histories` | `id` | `device_id`, `repair_ticket_id`, `reported_by_user_id` | Captures customer-reported prior repair history per ticket |
| 6 | `repair_quotations` | `id` (`repair_ticket_id, version` UK) | `repair_ticket_id`, `created_by_user_id`, `recorded_by_user_id` | Versioned cost estimates and approval decisions (1:N from `repair_tickets`) |
| 7 | `repair_assignments` | `id` | `repair_ticket_id`, `previous_technician_id`, `assigned_technician_id`, `assigned_by_user_id` | Tracks technician assignments and reassignments per ticket |
| 8 | `repair_ticket_parts` | `id` | `repair_ticket_id`, `part_id` | Associative (M:N bridge) table between `repair_tickets` and `parts` with unit cost/price snapshot |
| 9 | `repair_ticket_photos` | `id` | `repair_ticket_id`, `uploaded_by` | Stores before/during/after condition photos (1:N from `repair_tickets`) |
| 10 | `repair_ticket_logs` | `id` | `repair_ticket_id`, `user_id` | Ticket-level event timeline (1:N from `repair_tickets`) |
| 11 | `customer_messages` | `id` | `repair_ticket_id` | Portal messaging and post-repair 1–5 star ratings (1:N from `repair_tickets`) |
| 12 | `invoices` | `id` (`invoice_number` UK) | `repair_ticket_id` (UK), `customer_id`, `approved_quotation_id`, `processed_by_user_id` | Strictly 1:1 with `repair_tickets`; records payment method, amount received, and change given |
| 13 | `invoice_items` | `id` | `invoice_id`, `repair_ticket_part_id` | Itemized billing lines for an invoice (1:N from `invoices`) |
| 14 | `warranties` | `id` | `repair_ticket_id` (UK), `customer_id` | Strictly 1:1 with released `repair_tickets` |
| 15 | `warranty_claims` | `id` (`claim_number` UK) | `warranty_id`, `repair_ticket_id`, `customer_id` | Claims filed against an active warranty (1:N from `warranties`) |
| 16 | `suppliers` | `id` | — | 1:N to `parts` and `supplier_purchases` |
| 17 | `parts` | `id` (`code` UK, `barcode` UK) | `supplier_id` | Spare parts inventory with cost, markup, selling price, stock quantity, and reorder level (soft-deletable) |
| 18 | `supplier_purchases` | `id` | `supplier_id`, `part_id` | Restocking purchase records from suppliers |
| 19 | `stock_movements` | `id` | `part_id`, `repair_ticket_id`, `supplier_purchase_id`, `stock_count_id`, `user_id` | Immutable stock ledger (`in`, `manual_in`, `out`, `used`, `returned`, `damaged`, `adjustment`, `stock_count`) |
| 20 | `part_price_histories` | `id` | `part_id`, `changed_by` | Historical log of part cost, markup, and selling-price changes |
| 21 | `stock_counts` | `id` (`reference_number` UK) | `conducted_by`, `finalized_by` | Physical inventory count sessions |
| 22 | `stock_count_items` | `id` (`stock_count_id, part_id` UK) | `stock_count_id`, `part_id` | Associative bridge between `stock_counts` and `parts` with system vs. counted variance |
| 23 | `inquiries` | `id` (`reference_number` UK) | `customer_id`, `converted_repair_id` (UK) | Pre-visit customer inquiries; optionally converts 1:1 to a `repair_ticket` |
| 24 | `inquiry_messages` | `id` | `inquiry_id`, `sender_id` | Customer/staff inquiry conversation thread |
| 25 | `inquiry_message_attachments` | `id` | `inquiry_message_id` | Image attachments on inquiry messages |
| 26 | `inquiry_read_states` | `id` | `inquiry_id`, `user_id` | Unread tracking for customer and staff inquiry participants |
| 27 | `inquiry_status_histories` | `id` | `inquiry_id`, `changed_by` | Audit history of inquiry status changes |
| 28 | `system_notifications` | `id` | `repair_ticket_id` | In-system alerts (pickup ready, status updates, low stock, email failures) |
| 29 | `audit_logs` | `id` | `user_id` | System-wide audit trail (`user`, `inventory`, `login`) |
| 30 | `database_backups` | `id` | `created_by` | Local and off-site backup snapshot metadata |
| 31 | `monthly_revenues` | `id` (`year, month_number` UK) | — | Aggregated monthly revenue incremented upon invoice payment |
| 32 | `role_permissions` | `id` (`module, role` UK) | — | Configurable module-by-role access control matrix |
| 33 | `shop_settings` | `id` (`key` UK) | — | Key-value shop configuration (warranty days, default markup, SMTP email, backup schedule) |

> **Note on Laravel Framework Tables:** Standard Laravel infrastructure tables (`sessions`, `password_reset_tokens`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`) also exist in the database for session management, caching, and queuing, and are intentionally omitted from the business ERD to keep the academic diagram focused on domain data.

---

## How to Read This Diagram

- **Crow's-Foot Notation:**
  - `||--o{` means **One-to-Many (1 to 0..N)** — e.g., one `customer` can own zero or many `devices`.
  - `||--o|` means **One-to-One Optional (1 to 0..1)** — e.g., one `repair_ticket` has at most one `invoice` and at most one `warranty`.
- **Key Indicators:**
  - `PK` = Primary Key (uniquely identifies each row).
  - `FK` = Foreign Key (links to another table's primary key).
  - `UK` = Unique Key (enforces uniqueness, such as `ticket_number`, `invoice_number`, or 1:1 foreign keys).
- **Many-to-Many Bridges:** `repair_ticket_parts` resolves the many-to-many relationship between `repair_tickets` and `parts`; `stock_count_items` resolves the many-to-many relationship between `stock_counts` and `parts`.
