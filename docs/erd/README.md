# Entity-Relationship Diagram (ERD) Documentation

**Project:** iRepair Gadget Service Center — Repair Shop Management System  
**System Architecture:** Laravel 12 (PHP 8.4) / Relational Database (MySQL / SQLite)  
**Document Purpose:** Database Architecture Specification, Academic Systems Analysis, and Oral Defense Presentation

---

## 1. Database Architecture & Design Standards

The data model for the **iRepair Gadget Service Center** is designed in Third Normal Form (3NF) to eliminate data redundancy, prevent update anomalies, and enforce relational data integrity across multi-user concurrent workflows.

### Architectural Highlights
- **Primary Keys:** Synthetic surrogate auto-incrementing 64-bit integers (`bigint unsigned id`) are used across all entities for predictable indexing performance and uniform join syntax.
- **Foreign Keys (`FK`):** Every relational dependency is explicitly mapped at the database level with foreign key constraints. Child compositional records use `constrained()->cascadeOnDelete()` (e.g., ticket parts, invoice items, ticket logs), while historical audit/attribution references use `nullOnDelete()` (e.g., technician assignments, user audit actions).
- **Audit Traceability:** Universal `created_at` and `updated_at` timestamps are maintained across all operational tables. Critical business events additionally generate immutable rows in `audit_logs`, `repair_ticket_logs`, and `stock_movements`.
- **Public Portal Security:** Walk-in customers interact with the public tracking portal without passwords. Authentication uses composite tuple matching on `ticket_number` (`RS-XXXX`) and an indexed 4-character attribute `mobile_last4` extracted during registration.

---

## 2. Visual Entity-Relationship Diagram (Mermaid)

```mermaid
erDiagram

    %% --------------------------------------------------------
    %% User Management & Security
    %% --------------------------------------------------------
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
        bigint user_id FK "FK -> users.id"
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
        bigint created_by FK "FK -> users.id"
        timestamp created_at
        timestamp updated_at
    }

    %% --------------------------------------------------------
    %% Customer & Device Domain
    %% --------------------------------------------------------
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
        bigint customer_id FK "FK -> customers.id"
        string type
        string brand_model
        string serial_imei
        string accessories
        timestamp created_at
        timestamp updated_at
    }

    %% --------------------------------------------------------
    %% Supplier & Inventory Domain
    %% --------------------------------------------------------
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
        bigint supplier_id FK "FK -> suppliers.id"
        string supplier_name
        decimal unit_price
        unsigned_int stock_quantity
        unsigned_int reorder_level
        boolean reorder_requested
        timestamp created_at
        timestamp updated_at
    }

    SUPPLIER_PURCHASES {
        bigint id PK
        bigint supplier_id FK "FK -> suppliers.id"
        string supplier_name
        string part_name
        unsigned_int quantity
        decimal total_cost
        string purchase_date
        timestamp created_at
        timestamp updated_at
    }

    STOCK_MOVEMENTS {
        bigint id PK
        bigint part_id FK "FK -> parts.id"
        string part_name
        bigint repair_ticket_id FK "FK -> repair_tickets.id"
        string ticket_number
        string type
        unsigned_int quantity
        string supplier_name
        bigint user_id FK "FK -> users.id"
        timestamp created_at
        timestamp updated_at
    }

    %% --------------------------------------------------------
    %% Repair Tickets & Bench Execution
    %% --------------------------------------------------------
    REPAIR_TICKETS {
        bigint id PK
        string ticket_number UK
        bigint customer_id FK "FK -> customers.id"
        bigint device_id FK "FK -> devices.id"
        bigint technician_id FK "FK -> users.id"
        text problem_description
        decimal agreed_estimate
        boolean estimate_agreed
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
        text signature_svg_path
        timestamp released_at
        timestamp created_at
        timestamp updated_at
    }

    REPAIR_TICKET_PARTS {
        bigint id PK
        bigint repair_ticket_id FK "FK -> repair_tickets.id"
        bigint part_id FK "FK -> parts.id"
        string part_name
        string part_code
        decimal unit_price
        unsigned_int quantity
        timestamp created_at
        timestamp updated_at
    }

    REPAIR_TICKET_PHOTOS {
        bigint id PK
        bigint repair_ticket_id FK "FK -> repair_tickets.id"
        string stage
        string file_path
        string caption
        bigint uploaded_by FK "FK -> users.id"
        timestamp created_at
        timestamp updated_at
    }

    REPAIR_TICKET_LOGS {
        bigint id PK
        bigint repair_ticket_id FK "FK -> repair_tickets.id"
        bigint user_id FK "FK -> users.id"
        string actor_name
        text event_text
        timestamp created_at
        timestamp updated_at
    }

    CUSTOMER_MESSAGES {
        bigint id PK
        bigint repair_ticket_id FK "FK -> repair_tickets.id"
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
        bigint repair_ticket_id FK "FK -> repair_tickets.id"
        boolean is_read
        timestamp created_at
        timestamp updated_at
    }

    %% --------------------------------------------------------
    %% Billing, Revenue & Invoicing
    %% --------------------------------------------------------
    INVOICES {
        bigint id PK
        string invoice_number UK
        bigint repair_ticket_id FK "FK -> repair_tickets.id"
        bigint customer_id FK "FK -> customers.id"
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
        timestamp created_at
        timestamp updated_at
    }

    INVOICE_ITEMS {
        bigint id PK
        bigint invoice_id FK "FK -> invoices.id"
        bigint repair_ticket_part_id FK "FK -> repair_ticket_parts.id"
        string item_type
        string description
        string subtitle
        unsigned_int quantity
        decimal unit_price
        decimal amount
        timestamp created_at
        timestamp updated_at
    }

    MONTHLY_REVENUES {
        bigint id PK
        unsigned_smallint year
        unsigned_tinyint month_number
        string month_short
        decimal amount
        timestamp created_at
        timestamp updated_at
    }

    %% --------------------------------------------------------
    %% Warranty & Post-Release Services
    %% --------------------------------------------------------
    WARRANTIES {
        bigint id PK
        bigint repair_ticket_id FK "FK -> repair_tickets.id"
        bigint customer_id FK "FK -> customers.id"
        string parts_covered
        date starts_at
        date expires_at
        timestamp created_at
        timestamp updated_at
    }

    WARRANTY_CLAIMS {
        bigint id PK
        string claim_number UK
        bigint warranty_id FK "FK -> warranties.id"
        bigint repair_ticket_id FK "FK -> repair_tickets.id"
        bigint customer_id FK "FK -> customers.id"
        text issue_description
        string status
        timestamp created_at
        timestamp updated_at
    }

    %% ========================================================
    %% Relationships & Cardinalities
    %% ========================================================
    CUSTOMERS ||--o{ DEVICES : "registers"
    CUSTOMERS ||--o{ REPAIR_TICKETS : "submits"
    CUSTOMERS ||--o{ INVOICES : "billed_to"
    CUSTOMERS ||--o{ WARRANTIES : "holds"
    CUSTOMERS ||--o{ WARRANTY_CLAIMS : "files"

    DEVICES ||--o{ REPAIR_TICKETS : "diagnosed_in"

    USERS ||--o{ REPAIR_TICKETS : "assigned_to"
    USERS ||--o{ REPAIR_TICKET_PHOTOS : "uploaded_by"
    USERS ||--o{ REPAIR_TICKET_LOGS : "authored_by"
    USERS ||--o{ STOCK_MOVEMENTS : "recorded_by"
    USERS ||--o{ AUDIT_LOGS : "performed_by"
    USERS ||--o{ DATABASE_BACKUPS : "created_by"

    SUPPLIERS ||--o{ PARTS : "supplies"
    SUPPLIERS ||--o{ SUPPLIER_PURCHASES : "sold_by"

    PARTS ||--o{ REPAIR_TICKET_PARTS : "allocated_to"
    PARTS ||--o{ STOCK_MOVEMENTS : "transacted_in"

    REPAIR_TICKETS ||--o{ REPAIR_TICKET_PARTS : "contains"
    REPAIR_TICKETS ||--o{ REPAIR_TICKET_PHOTOS : "documents"
    REPAIR_TICKETS ||--o{ REPAIR_TICKET_LOGS : "logs"
    REPAIR_TICKETS ||--o{ CUSTOMER_MESSAGES : "thread_for"
    REPAIR_TICKETS ||--o{ STOCK_MOVEMENTS : "triggers"
    REPAIR_TICKETS ||--|| INVOICES : "generates"
    REPAIR_TICKETS ||--o| WARRANTIES : "activates"
    REPAIR_TICKETS ||--o{ WARRANTY_CLAIMS : "referenced_in"
    REPAIR_TICKETS ||--o{ SYSTEM_NOTIFICATIONS : "alerts_on"

    INVOICES ||--|{ INVOICE_ITEMS : "itemized_into"
    REPAIR_TICKET_PARTS ||--o| INVOICE_ITEMS : "billed_as"

    WARRANTIES ||--o{ WARRANTY_CLAIMS : "covered_under"
```

---

## 3. Data Dictionary & Entity Catalog

### Domain 1: User Management & Governance

#### Table: `users`
Represents internal service center staff with assigned system roles.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique user identifier |
| `name` | `VARCHAR(255)` | No | — | Staff member full name |
| `email` | `VARCHAR(255)` | No | Unique | Login email address |
| `role` | `VARCHAR(255)` | No | Index | `Administrator`, `Shop Manager`, `Technician`, `Inventory Staff`, or `Cashier` |
| `contact_number` | `VARCHAR(100)` | Yes | — | Staff phone number |
| `specialty` | `VARCHAR(255)` | Yes | — | Hardware specialty (e.g., Apple iOS, Board Micro-soldering, Android) |
| `is_active` | `BOOLEAN` | No | Default `1` | Login authorization toggle |
| `email_verified_at` | `TIMESTAMP` | Yes | — | Email verification timestamp |
| `password` | `VARCHAR(255)` | No | — | Bcrypt-hashed authentication password |
| `remember_token` | `VARCHAR(100)` | Yes | — | Session remember token |
| `created_at` / `updated_at` | `TIMESTAMP` | Yes | — | Laravel audit timestamps |

#### Table: `role_permissions`
Stores fine-grained module access permissions per role.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique record identifier |
| `module` | `VARCHAR(255)` | No | Unique (Composite) | Module name (`Customers`, `Repairs and Devices`, `Settings`, etc.) |
| `role` | `VARCHAR(255)` | No | Unique (Composite) | Target user role |
| `is_allowed` | `BOOLEAN` | No | Default `1` | Authorization flag |

#### Table: `shop_settings`
Dynamic key-value storage for business configuration, SMTP credentials, and automated backup schedules.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique setting identifier |
| `key` | `VARCHAR(255)` | No | Unique | Configuration key (`shop_name`, `mail_host`, `backup_auto_time`, etc.) |
| `value` | `TEXT` | Yes | — | Serialized or string value |

#### Table: `audit_logs`
Chronological traceability log across User Activity, Inventory Changes, Repair History, and Login Events.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique audit entry identifier |
| `category` | `VARCHAR(255)` | No | Index | `user`, `inventory`, `repair`, or `login` |
| `user_id` | `BIGINT UNSIGNED` | Yes | FK -> `users.id` (nullOnDelete) | Actor user account if authenticated |
| `actor_name` | `VARCHAR(255)` | No | — | Snapshot of user name or system daemon |
| `ticket_number` | `VARCHAR(255)` | Yes | — | Correlated repair ticket reference if applicable |
| `action_text` | `TEXT` | No | — | Human-readable event description |
| `ip_address` | `VARCHAR(45)` | Yes | — | Client IPv4 or IPv6 address |

#### Table: `database_backups`
Metadata registry of on-demand and automated database backup snapshots.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique backup record identifier |
| `name` | `VARCHAR(255)` | No | — | Human-friendly snapshot title |
| `filename` | `VARCHAR(255)` | No | — | Physical file stored under `storage/app/backups/` |
| `destination` | `VARCHAR(255)` | No | — | `Local`, `Email`, `S3`, `Both`, or `Off-site` |
| `size_label` | `VARCHAR(255)` | No | — | Formatted byte size (e.g., `48.2 KB`) |
| `created_by` | `BIGINT UNSIGNED` | Yes | FK -> `users.id` (nullOnDelete) | Administrator who initiated snapshot |

---

### Domain 2: Customer & Device Domain

#### Table: `customers`
Stores client profile information.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique customer identifier |
| `name` | `VARCHAR(255)` | No | — | Customer full name |
| `mobile` | `VARCHAR(255)` | No | — | Full contact phone number |
| `mobile_last4` | `VARCHAR(4)` | No | Index | Last four digits used for tracking portal verification |
| `email` | `VARCHAR(255)` | Yes | — | Email for receipts and milestone updates |
| `address` | `VARCHAR(255)` | Yes | — | Physical mailing/residence address |

#### Table: `devices`
Represents physical hardware units submitted for service.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique device identifier |
| `customer_id` | `BIGINT UNSIGNED` | No | FK -> `customers.id` (cascadeOnDelete) | Device owner |
| `type` | `VARCHAR(255)` | No | Default `'Phone'` | `Phone`, `Tablet`, `Laptop`, or `Other` |
| `brand_model` | `VARCHAR(255)` | No | — | Device make and model (e.g., `iPhone 14 Pro`) |
| `serial_imei` | `VARCHAR(255)` | Yes | — | Serial number or 15-digit IMEI |
| `accessories` | `VARCHAR(255)` | Yes | — | Received items (case, charger, SIM tray) |

---

### Domain 3: Parts Inventory & Procurement

#### Table: `suppliers`
Wholesale parts vendors and distributors.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique supplier identifier |
| `name` | `VARCHAR(255)` | No | — | Supplier enterprise name |
| `contact_number` | `VARCHAR(255)` | Yes | — | Contact telephone or mobile |
| `parts_supplied` | `VARCHAR(255)` | Yes | — | Overview of catalog (e.g., OEM screens, batteries) |

#### Table: `parts`
Stock inventory catalog with automated reorder alerting thresholds.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique part identifier |
| `code` | `VARCHAR(255)` | No | Unique | Stock keeping unit (e.g., `P-101`) |
| `name` | `VARCHAR(255)` | No | — | Component description (e.g., `OLED Display Assembly`) |
| `supplier_id` | `BIGINT UNSIGNED` | Yes | FK -> `suppliers.id` (nullOnDelete) | Default vendor |
| `supplier_name` | `VARCHAR(255)` | Yes | — | Vendor name snapshot |
| `unit_price` | `DECIMAL(10,2)` | No | Default `0.00` | Retail billing price per unit |
| `stock_quantity` | `UNSIGNED INT` | No | Default `0` | Available shelf stock count |
| `reorder_level` | `UNSIGNED INT` | No | Default `2` | Minimum inventory threshold triggering alert |
| `reorder_requested` | `BOOLEAN` | No | Default `0` | Active replenishment flag |

#### Table: `supplier_purchases`
Historical procurement records tracking restock shipments and expenditures.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique purchase record identifier |
| `supplier_id` | `BIGINT UNSIGNED` | Yes | FK -> `suppliers.id` (nullOnDelete) | Supplier source |
| `supplier_name` | `VARCHAR(255)` | No | — | Vendor name snapshot |
| `part_name` | `VARCHAR(255)` | Yes | — | Item purchased |
| `quantity` | `UNSIGNED INT` | No | Default `1` | Units received |
| `total_cost` | `DECIMAL(10,2)` | No | Default `0.00` | Total purchase expenditure |
| `purchase_date` | `VARCHAR(255)` | No | — | Date string of invoice |

#### Table: `stock_movements`
Double-entry inventory audit trail documenting additions, deductions, and allocations.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique movement identifier |
| `part_id` | `BIGINT UNSIGNED` | Yes | FK -> `parts.id` (nullOnDelete) | Affected component |
| `part_name` | `VARCHAR(255)` | No | — | Component name snapshot |
| `repair_ticket_id`| `BIGINT UNSIGNED` | Yes | FK -> `repair_tickets.id` (nullOnDelete) | Associated job if used in repair |
| `ticket_number` | `VARCHAR(255)` | Yes | — | Ticket reference snapshot (`RS-XXXX`) |
| `type` | `VARCHAR(255)` | No | — | `restock`, `used`, `adjustment_in`, `adjustment_out`, `returned` |
| `quantity` | `UNSIGNED INT` | No | — | Quantity transacted |
| `supplier_name` | `VARCHAR(255)` | Yes | — | Vendor if restock movement |
| `user_id` | `BIGINT UNSIGNED` | Yes | FK -> `users.id` (nullOnDelete) | Staff member executing movement |

---

### Domain 4: Repair Ticketing & Workshop Tracking

#### Table: `repair_tickets`
The central operational aggregate tracking diagnosis, parts allocation, costs, bench status, and release authorization.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique repair ticket identifier |
| `ticket_number` | `VARCHAR(255)` | No | Unique | Reference code formatted as `RS-XXXX` |
| `customer_id` | `BIGINT UNSIGNED` | No | FK -> `customers.id` (cascadeOnDelete) | Client record |
| `device_id` | `BIGINT UNSIGNED` | No | FK -> `devices.id` (cascadeOnDelete) | Target hardware unit |
| `technician_id` | `BIGINT UNSIGNED` | Yes | FK -> `users.id` (nullOnDelete) | Assigned bench technician |
| `problem_description` | `TEXT` | No | — | Customer-reported defect |
| `agreed_estimate` | `DECIMAL(10,2)` | Yes | — | Upfront estimate amount if discussed |
| `estimate_agreed` | `BOOLEAN` | No | Default `0` | Enforced customer estimate confirmation |
| `status` | `VARCHAR(255)` | No | Index | `Received`, `Diagnosing`, `Waiting for parts`, `Under repair`, `Testing`, `Ready for pickup`, `Completed`, `Released` |
| `due_date` | `DATE` | Yes | Index | Estimated completion target date |
| `due_label` | `VARCHAR(255)` | Yes | — | Turnaround category (e.g., `Same day`, `Tomorrow`, `2-3 days`) |
| `powers_on` | `BOOLEAN` | No | Default `1` | Pre-repair checklist: power status |
| `accessories_received` | `BOOLEAN` | No | Default `0` | Pre-repair checklist: accessories logged |
| `sim_sd_removed` | `BOOLEAN` | No | Default `0` | Pre-repair checklist: SIM & SD card removed |
| `backup_offered` | `BOOLEAN` | No | Default `1` | Pre-repair checklist: customer data backup advised |
| `findings` | `TEXT` | Yes | — | Technical diagnostic notes |
| `customer_explanation` | `TEXT` | Yes | — | Plain-language fault explanation for portal |
| `recommended_repair` | `TEXT` | Yes | — | Proposed technical solution |
| `technician_remarks` | `TEXT` | Yes | — | Private workshop notes |
| `labor_cost` | `DECIMAL(10,2)` | No | Default `0.00` | Bench labor charge |
| `service_fee` | `DECIMAL(10,2)` | No | Default `0.00` | Intake diagnostic / bench fee |
| `discount` | `DECIMAL(10,2)` | No | Default `0.00` | Applied ticket discount |
| `signature_name` | `VARCHAR(255)` | Yes | — | Typed full name of customer on release |
| `signature_svg_path`| `LONGTEXT` | Yes | — | Base64 / SVG vector capture from digital signature pad |
| `released_at` | `TIMESTAMP` | Yes | — | Exact timestamp device was handed over |

#### Table: `repair_ticket_parts`
Bill of materials linking replacement parts from inventory to an active repair ticket.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique record identifier |
| `repair_ticket_id`| `BIGINT UNSIGNED` | No | FK -> `repair_tickets.id` (cascadeOnDelete) | Target repair ticket |
| `part_id` | `BIGINT UNSIGNED` | Yes | FK -> `parts.id` (nullOnDelete) | Catalog component |
| `part_name` | `VARCHAR(255)` | No | — | Part description snapshot |
| `part_code` | `VARCHAR(255)` | Yes | — | Part SKU snapshot |
| `unit_price` | `DECIMAL(10,2)` | No | Default `0.00` | Price per unit at allocation time |
| `quantity` | `UNSIGNED INT` | No | Default `1` | Number of units installed |

#### Table: `repair_ticket_photos`
Multi-stage visual documentation uploaded by technicians or customers.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique photo identifier |
| `repair_ticket_id`| `BIGINT UNSIGNED` | No | FK -> `repair_tickets.id` (cascadeOnDelete) | Associated ticket |
| `stage` | `VARCHAR(255)` | No | — | `before_front`, `before_back`, `during`, `after`, or `customer_upload` |
| `file_path` | `VARCHAR(255)` | No | — | Path stored under `storage/app/public/` |
| `caption` | `VARCHAR(255)` | Yes | — | Photo caption or description |
| `uploaded_by` | `BIGINT UNSIGNED` | Yes | FK -> `users.id` (nullOnDelete) | Staff member who uploaded image |

#### Table: `repair_ticket_logs`
Chronological event timeline for each repair ticket.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique log identifier |
| `repair_ticket_id`| `BIGINT UNSIGNED` | No | FK -> `repair_tickets.id` (cascadeOnDelete) | Associated ticket |
| `user_id` | `BIGINT UNSIGNED` | Yes | FK -> `users.id` (nullOnDelete) | Author user ID |
| `actor_name` | `VARCHAR(255)` | No | — | Name of staff actor or customer |
| `event_text` | `TEXT` | No | — | Description of change (status change, note, part added) |

#### Table: `customer_messages`
Two-way chat thread between the customer on the tracking portal and the shop staff.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique message identifier |
| `repair_ticket_id`| `BIGINT UNSIGNED` | No | FK -> `repair_tickets.id` (cascadeOnDelete) | Associated ticket |
| `sender_type` | `VARCHAR(255)` | No | — | `'customer'` or `'staff'` |
| `sender_name` | `VARCHAR(255)` | No | — | Display author name |
| `body` | `TEXT` | No | — | Message text content |
| `attachment_path`| `VARCHAR(255)` | Yes | — | Image attachment path if provided |
| `is_read` | `BOOLEAN` | No | Default `0` | Unread badge indicator |

#### Table: `system_notifications`
In-app and email alert queue for low inventory, new portal inquiries, and repair status milestones.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique notification identifier |
| `type` | `VARCHAR(255)` | No | Index | `Backup`, `Inventory`, `Repair`, `Message`, `Payment` |
| `channel` | `VARCHAR(255)` | No | Default `'Email'` | Target notification channel (`Email`, `System`) |
| `message` | `TEXT` | No | — | Notification message body |
| `repair_ticket_id`| `BIGINT UNSIGNED` | Yes | FK -> `repair_tickets.id` (nullOnDelete) | Correlated repair ticket |
| `is_read` | `BOOLEAN` | No | Default `0`, Index | Staff read/unread toggle |

---

### Domain 5: Invoicing, Payments & Revenue Accounting

#### Table: `invoices`
Counter settlement invoice synchronized directly with the repair ticket.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique invoice identifier |
| `invoice_number` | `VARCHAR(255)` | No | Unique | Reference formatted as `INV-XXXX` |
| `repair_ticket_id`| `BIGINT UNSIGNED` | No | FK -> `repair_tickets.id` (Unique, cascadeOnDelete) | Exactly 1:1 relation to repair ticket |
| `customer_id` | `BIGINT UNSIGNED` | No | FK -> `customers.id` (cascadeOnDelete) | Billed client |
| `subtotal` | `DECIMAL(10,2)` | No | Default `0.00` | Sum of parts, labor, fees, and add-ons |
| `discount` | `DECIMAL(10,2)` | No | Default `0.00` | Deducted concession amount |
| `total_due` | `DECIMAL(10,2)` | No | Default `0.00` | Final payable balance (`subtotal - discount`) |
| `amount_received`| `DECIMAL(10,2)` | No | Default `0.00` | Tendered cash or transfer amount |
| `change_given` | `DECIMAL(10,2)` | No | Default `0.00` | Cash change returned to customer |
| `payment_status` | `VARCHAR(255)` | No | Default `'Unpaid'`, Index | `'Unpaid'` or `'Paid'` |
| `payment_method` | `VARCHAR(255)` | Yes | — | `Cash`, `GCash`, or `Bank transfer` |
| `payment_reference`| `VARCHAR(255)`| Yes | — | Check / e-wallet transaction reference number |
| `issued_at` | `TIMESTAMP` | Yes | — | Timestamp invoice was created |
| `paid_at` | `TIMESTAMP` | Yes | — | Timestamp counter payment was recorded |

#### Table: `invoice_items`
Itemized line entries combining labor, diagnostics, parts, and custom counter add-ons.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique line item identifier |
| `invoice_id` | `BIGINT UNSIGNED` | No | FK -> `invoices.id` (cascadeOnDelete) | Parent counter invoice |
| `repair_ticket_part_id` | `BIGINT UNSIGNED` | Yes | FK -> `repair_ticket_parts.id` (cascadeOnDelete) | Originating repair part if applicable |
| `item_type` | `VARCHAR(255)` | No | Default `'addon'` | `labor`, `diagnostic`, `part`, `addon` |
| `description` | `VARCHAR(255)` | No | — | Primary line item description |
| `subtitle` | `VARCHAR(255)` | Yes | — | Optional secondary line (part SKU, brand) |
| `quantity` | `UNSIGNED INT` | No | Default `1` | Units billed |
| `unit_price` | `DECIMAL(10,2)` | No | Default `0.00` | Unit price |
| `amount` | `DECIMAL(10,2)` | No | Default `0.00` | Line item total (`quantity * unit_price`) |

#### Table: `monthly_revenues`
Aggregate monthly accounting metrics for high-speed historical analytics.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique record identifier |
| `year` | `UNSIGNED SMALLINT`| No | Unique (Composite) | Calendar year (e.g., `2026`) |
| `month_number` | `UNSIGNED TINYINT` | No | Unique (Composite) | Month integer (`1` to `12`) |
| `month_short` | `VARCHAR(3)` | No | — | Three-letter month code (e.g., `Nov`) |
| `amount` | `DECIMAL(12,2)` | No | Default `0.00` | Aggregate monthly revenue in PHP |

---

### Domain 6: Post-Release Warranty & Claims

#### Table: `warranties`
Post-service guarantee generated automatically upon device release.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique warranty identifier |
| `repair_ticket_id`| `BIGINT UNSIGNED` | No | FK -> `repair_tickets.id` (Unique, cascadeOnDelete) | Exactly 1:1 relation to serviced ticket |
| `customer_id` | `BIGINT UNSIGNED` | No | FK -> `customers.id` (cascadeOnDelete) | Covered customer |
| `parts_covered` | `VARCHAR(255)` | No | — | Summary of guaranteed components & labor |
| `starts_at` | `DATE` | No | — | Effective start date (`released_at` date) |
| `expires_at` | `DATE` | No | — | Coverage expiration date based on shop settings |

#### Table: `warranty_claims`
Formal claims submitted for recurring hardware defects during active warranty windows.

| Column | Type | Nullable | Key / Constraint | Description |
| :--- | :--- | :---: | :---: | :--- |
| `id` | `BIGINT UNSIGNED` | No | PK | Unique claim identifier |
| `claim_number` | `VARCHAR(255)` | No | Unique | Reference formatted as `WC-XXX` |
| `warranty_id` | `BIGINT UNSIGNED` | No | FK -> `warranties.id` (cascadeOnDelete) | Parent warranty policy |
| `repair_ticket_id`| `BIGINT UNSIGNED` | No | FK -> `repair_tickets.id` (cascadeOnDelete) | Originating repair job |
| `customer_id` | `BIGINT UNSIGNED` | No | FK -> `customers.id` (cascadeOnDelete) | Filing customer |
| `issue_description` | `TEXT` | No | — | Details of recurring malfunction |
| `status` | `VARCHAR(255)` | No | Default `'Open'` | `'Open'` or `'Resolved'` |

---

## 4. Master Foreign Key (FK) Reference Table (All 28 Foreign Keys)

| Originating Table | Foreign Key Column | Target Table | Target Primary Key | On Delete Constraint | Business Relationship & Referential Purpose |
| :--- | :--- | :--- | :--- | :---: | :--- |
| `devices` | `customer_id` | `customers` | `id` | `CASCADE` | Device belongs to a customer profile. |
| `parts` | `supplier_id` | `suppliers` | `id` | `SET NULL` | Catalog part is procured from a preferred vendor. |
| `supplier_purchases` | `supplier_id` | `suppliers` | `id` | `SET NULL` | Restock order placed with a specific vendor. |
| `repair_tickets` | `customer_id` | `customers` | `id` | `CASCADE` | Client submitting the repair ticket. |
| `repair_tickets` | `device_id` | `devices` | `id` | `CASCADE` | Hardware unit being serviced. |
| `repair_tickets` | `technician_id` | `users` | `id` | `SET NULL` | Technician assigned to diagnose/repair ticket. |
| `repair_ticket_parts` | `repair_ticket_id` | `repair_tickets`| `id` | `CASCADE` | Bill of materials line item on repair ticket. |
| `repair_ticket_parts` | `part_id` | `parts` | `id` | `SET NULL` | Source component deducted from inventory. |
| `repair_ticket_photos`| `repair_ticket_id` | `repair_tickets`| `id` | `CASCADE` | Diagnostic/repair photo evidence for ticket. |
| `repair_ticket_photos`| `uploaded_by` | `users` | `id` | `SET NULL` | Staff member who captured/uploaded photo. |
| `repair_ticket_logs` | `repair_ticket_id` | `repair_tickets`| `id` | `CASCADE` | Timeline entry for repair ticket. |
| `repair_ticket_logs` | `user_id` | `users` | `id` | `SET NULL` | Staff member responsible for logged event. |
| `customer_messages` | `repair_ticket_id` | `repair_tickets`| `id` | `CASCADE` | Customer portal message thread item. |
| `stock_movements` | `part_id` | `parts` | `id` | `SET NULL` | Component whose stock was adjusted/deducted. |
| `stock_movements` | `repair_ticket_id` | `repair_tickets`| `id` | `SET NULL` | Repair ticket consuming the replacement part. |
| `stock_movements` | `user_id` | `users` | `id` | `SET NULL` | Staff member authorizing stock movement. |
| `invoices` | `repair_ticket_id` | `repair_tickets`| `id` | `CASCADE` | Exactly 1:1 billing invoice for repair ticket. |
| `invoices` | `customer_id` | `customers` | `id` | `CASCADE` | Billed client on the invoice. |
| `invoice_items` | `invoice_id` | `invoices` | `id` | `CASCADE` | Line item breakdown belonging to invoice. |
| `invoice_items` | `repair_ticket_part_id`| `repair_ticket_parts`| `id` | `CASCADE` | Part line item synchronized from repair ticket part. |
| `warranties` | `repair_ticket_id` | `repair_tickets`| `id` | `CASCADE` | Exactly 1:1 post-release warranty for ticket. |
| `warranties` | `customer_id` | `customers` | `id` | `CASCADE` | Covered customer holding the warranty. |
| `warranty_claims` | `warranty_id` | `warranties` | `id` | `CASCADE` | Active warranty policy covering the claim. |
| `warranty_claims` | `repair_ticket_id` | `repair_tickets`| `id` | `CASCADE` | Original repair ticket subject to recurring issue. |
| `warranty_claims` | `customer_id` | `customers` | `id` | `CASCADE` | Customer filing the warranty claim. |
| `system_notifications`| `repair_ticket_id`| `repair_tickets`| `id` | `SET NULL` | Repair ticket context for system notification. |
| `audit_logs` | `user_id` | `users` | `id` | `SET NULL` | Staff actor whose activity is audited. |
| `database_backups` | `created_by` | `users` | `id` | `SET NULL` | Administrator who created database backup. |

---

## 5. Exporting the ERD for Academic Papers & Presentations

The ERD files can be converted into publication-grade images (300+ DPI PNG, vector SVG, or PDF) for Microsoft Word, Google Docs, LaTeX, or presentation slides:

### Method A: Mermaid CLI (`mmdc`)
```bash
# Export as high-resolution PNG (scale 3 = 300+ DPI print quality)
npx -y @mermaid-js/mermaid-cli -i docs/erd/erd.mmd -o docs/erd/erd.png -b white -s 3

# Export as lossless scalable vector graphic (SVG)
npx -y @mermaid-js/mermaid-cli -i docs/erd/erd.mmd -o docs/erd/erd.svg -b white
```

### Method B: PlantUML CLI / Extension
```bash
# Export PlantUML ERD using PlantUML JAR
plantuml -tpng docs/erd/erd.puml
plantuml -tsvg docs/erd/erd.puml
```

### Method C: Web-Based Live Editors (No Installation Required)
1. **Mermaid Live:** Visit [https://mermaid.live](https://mermaid.live), paste the contents of `docs/erd/erd.mmd`, and export as SVG or PNG.
2. **PlantText:** Visit [https://www.planttext.com](https://www.planttext.com), paste the contents of `docs/erd/erd.puml`, and export your diagram.
3. **Draw.io:** Open [https://app.diagrams.net](https://app.diagrams.net), go to **Arrange -> Insert -> Advanced -> Mermaid...**, paste `docs/erd/erd.mmd`, and customize layout or typography.
