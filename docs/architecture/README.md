# iRepairLink — Complete System Architecture Documentation

**System Name:** iRepairLink (iRepair Gadget Service Center — RepairDesk & Customer Tracking Portal)  
**Technology Stack:** Laravel 13 (`^13.17`), PHP 8.3+/8.4, Blade + Tailwind CSS v4 (`@tailwindcss/vite`), Alpine.js (`^3.17.5`), Vite 8, MySQL / SQLite  
**Analysis Basis:** Direct static and structural analysis of the existing repository (no source code modified)  
**Test Baseline Observed:** `php artisan test --compact` — 43 tests, 542 assertions passing  
**Date:** 2026-11-23

---

## Executive Summary

**iRepairLink** is a server-rendered **Modular Monolith** built on Laravel 13 that manages the complete end-to-end lifecycle of a gadget repair shop: walk-in customer and multi-device registration, customer-reported previous repair history, technical bench diagnosis, versioned repair quotations with explicit customer approval/decline branching, parts inventory allocation with stock movement auditing, counter billing and device release, automated warranty activation and claims, and a passwordless mobile-first **Customer Tracking Portal** (`/track`).

The application separates responsibilities across **11 HTTP controllers**, **10 domain services**, **24 Eloquent models**, **6 authorization policies**, **4 domain events with 5 listeners**, **6 transactional mailables**, **3 Artisan console commands**, and **31 database tables** (23 domain tables + 8 Laravel infrastructure tables).

A core architectural strength of the current codebase is its **separation of duties across staff roles** (`Technician`, `Cashier`, `Shop Manager`, `Inventory Staff`, `Administrator`) and **strict state/financial gating** (normal repairs and parts usage are blocked until a quotation is approved; Cashier payment is blocked until a ticket is `Ready for pickup` with an approved quotation; device release is blocked until the invoice is `Paid`). At the same time, this analysis identifies concrete **inconsistencies, security weaknesses, and outdated legacy documentation**—all clearly separated between **Current Implementation** and **Proposed Improvements** for review before any code changes are made.

---

## Document Index

| # | Document | Purpose & Contents |
|---|---|---|
| **01** | [System Architecture Overview](01-system-architecture-overview.md) | Architectural style, backend & frontend structure, module responsibilities, inter-component communication, and technology inventory |
| **02** | [System Context Diagram](02-system-context-diagram.md) | C4 Level-1 System Context diagram, system boundary, external actors, and third-party/OS integrations |
| **03** | [Component Diagram](03-component-diagram.md) | C4 Level-3 Component diagram across Presentation, Routing/Security, Controller, Service, Event, Persistence, and Infrastructure layers |
| **04** | [Database ERD & Relationships](04-database-erd.md) | Complete actual ERD (including `device_repair_histories` and `repair_quotations`), cardinality analysis, foreign key table, and schema drift findings |
| **05** | [Use Case Diagram](05-use-case-diagram.md) | Actor-to-use-case mapping for Walk-in Customer, Technician, Cashier, Shop Manager, Inventory Staff, and Administrator |
| **06** | [Activity Diagrams](06-activity-diagrams.md) | Swimlane activity diagrams for intake & repair history, diagnosis & quotation approval/decline, payment & release, and inventory management |
| **07** | [Repair Process Flowchart](07-repair-process-flowchart.md) | End-to-end repair lifecycle flowchart and formal ticket/quotation/payment state machine |
| **08** | [Sequence Diagrams](08-sequence-diagrams.md) | Detailed interaction sequences for authentication, intake, quotation & revision, parts & low-stock alerts, payment & release, and customer portal |
| **09** | [Role Permission Matrix](09-role-permission-matrix.md) | Dynamic `RolePermission` matrix, Policy CRUD enforcement per role, and RBAC shadowing/inconsistency analysis |
| **10** | [Data Flow Diagram](10-data-flow-diagram.md) | Context-level (DFD Level 0) and functional decomposition (DFD Level 1) data flows across processes and data stores |
| **11** | [Deployment Architecture](11-deployment-architecture.md) | Current single-node deployment topology (`start.sh`, MySQL/SQLite fallback, storage fallback, cron scheduler) and production target architecture |
| **12** | [Architecture Decision Records](12-architecture-decision-records.md) | 8 formal ADRs documenting key design choices, trade-offs, and consequences observed in the codebase |
| **13** | [Findings, Weaknesses & Recommendations](13-findings-and-recommendations.md) | Prioritized security, business-logic, concurrency, and documentation gaps separating current state vs. proposed improvements |

---

## Coverage Map vs. Analysis Scope

| Analysis Topic | Primary Document(s) |
|---|---|
| 1. Current system architecture | [01-system-architecture-overview.md](01-system-architecture-overview.md), [03-component-diagram.md](03-component-diagram.md) |
| 2. Existing frontend and backend structure | [01-system-architecture-overview.md](01-system-architecture-overview.md) |
| 3. Database architecture and ERD | [04-database-erd.md](04-database-erd.md) |
| 4. Entity and database relationships | [04-database-erd.md](04-database-erd.md) |
| 5. Authentication and authorization | [01-system-architecture-overview.md](01-system-architecture-overview.md), [09-role-permission-matrix.md](09-role-permission-matrix.md), [13-findings-and-recommendations.md](13-findings-and-recommendations.md) |
| 6. Role-Based Access Control (Manager, Cashier, Technician, Admin, Inventory) | [09-role-permission-matrix.md](09-role-permission-matrix.md) |
| 7. CRUD permission structure | [09-role-permission-matrix.md](09-role-permission-matrix.md) |
| 8. Customer and device registration | [06-activity-diagrams.md](06-activity-diagrams.md), [08-sequence-diagrams.md](08-sequence-diagrams.md) |
| 9. Previous device repair history | [04-database-erd.md](04-database-erd.md), [06-activity-diagrams.md](06-activity-diagrams.md), [08-sequence-diagrams.md](08-sequence-diagrams.md) |
| 10. Device diagnosis and repair quotation | [06-activity-diagrams.md](06-activity-diagrams.md), [07-repair-process-flowchart.md](07-repair-process-flowchart.md), [08-sequence-diagrams.md](08-sequence-diagrams.md) |
| 11. Customer approval and declined quotation workflow | [06-activity-diagrams.md](06-activity-diagrams.md), [07-repair-process-flowchart.md](07-repair-process-flowchart.md), [08-sequence-diagrams.md](08-sequence-diagrams.md) |
| 12. Repair progress and status management | [07-repair-process-flowchart.md](07-repair-process-flowchart.md) |
| 13. Cashier payment and device release | [06-activity-diagrams.md](06-activity-diagrams.md), [08-sequence-diagrams.md](08-sequence-diagrams.md) |
| 14. Inventory management | [06-activity-diagrams.md](06-activity-diagrams.md), [08-sequence-diagrams.md](08-sequence-diagrams.md) |
| 15. Customer tracking and notifications | [02-system-context-diagram.md](02-system-context-diagram.md), [08-sequence-diagrams.md](08-sequence-diagrams.md), [10-data-flow-diagram.md](10-data-flow-diagram.md) |

---

## Key Architectural Highlights & Critical Observations for Panel Defense

1. **Source-of-Truth Alignment:** Existing diagrams in `docs/erd/` and `docs/flowcharts/` reflect an earlier Laravel 12 design (pre-`2026_11_23_000001` migration and pre-RBAC hardening). The documents in `docs/architecture/` are derived **exclusively from the current codebase** (`routes/web.php`, `app/`, `database/migrations/`, `resources/`).
2. **Five Implemented Roles vs. Three Core Workshop Roles:** While the capstone domain highlights **Shop Manager**, **Cashier**, and **Technician**, the codebase implements **five** roles (`Administrator`, `Shop Manager`, `Technician`, `Inventory Staff`, `Cashier`) where `Shop Manager` is strictly read-only monitoring and `Administrator` owns configuration, users, backups, and overrides.
3. **Top Findings Requiring Review Before Next Implementation Phase:**
   - **Quotation vs. Attached Parts Sync Gap:** `InvoicePaymentService::syncInvoiceForTicket()` ignores `repair_ticket_parts` and `addon` items when an approved `RepairQuotation` exists (`app/Services/InvoicePaymentService.php`).
   - **RBAC Shadowing:** Hard-coded role guards in Policies and Controllers override `RolePermission` toggles made in `/users`.
   - **Unprotected Notification & Photo Endpoints:** `AdminController::notifications()` lacks role scoping/authorization checks, and `GET /repair-photos-view/{photo}` is publicly enumerable by integer ID.
   - **Synchronous Mail Dispatch Inside Transactions & No Rate Limiting:** `POST /login` and `GET /track` have no throttling, and mail listeners run synchronously without `ShouldQueue`.
   - **SQL Export Drift:** `php artisan db:export-sql` (`ExportMysqlSql.php`) omits the `2026_11_23_000001_add_repair_history_and_quotations_tables.php` migration. *(Resolved 2026-12-13: command removed.)*
