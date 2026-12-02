# iRepairLink — UX Improvement Plan & Design System

**Plan Date:** November 24, 2026  
**Objective:** Transform iRepairLink into a cohesive, minimalist, role-connected repair shop workspace without rewriting backend architecture, breaking existing database relationships, or violating any business rule.

---

## 1. Design System Specification (UI/UX Pro Max)

### 1.1 Aesthetic Direction: "Precision Service Bench"
iRepairLink is an operational tool used all day by counter cashiers, bench technicians, inventory clerks, and managers. It should feel like a real, purpose-built software product—fast to scan, unambiguous in hierarchy, zero decorative AI clutter (no gradient text, no arbitrary decorative cards, no bloated 40px page titles).

### 1.2 Color Tokens (Light & Dark Theme Parity)
Preserving iRepairLink's physical shop identity (`#0B0B0B` carbon, `#F5A623` service amber, `#F4F2ED` bench stone) while supporting an accessible, eye-strain-free **Dark Mode** across **every** page (Login, Staff Workspace, and Customer Portal):

| Token | Light Mode | Dark Mode | Role |
|---|---|---|---|
| `--surface-app` | `#F4F2ED` | `#0F1115` | Application canvas |
| `--surface-panel` | `#FFFFFF` | `#171A21` | Cards, panels, tables, modals |
| `--surface-subtle` | `#FBFAF7` | `#1E222B` | Inset boxes, summary strips |
| `--surface-table-head` | `#F7F5F0` | `#1B1F27` | Table header rows |
| `--surface-hover` | `#FBF7EC` | `#232834` | Table row hover |
| `--ink-primary` | `#15211D` | `#E8ECF2` | Primary body & headings |
| `--ink-muted` | `#4F5D56` | `#9CA7B8` | Secondary metadata & labels |
| `--border-panel` | `#E3DFD5` | `#2A303D` | Panel & card borders |
| `--border-row` | `#E6EAE4` | `#252A36` | Table row & list dividers |
| `--border-input` | `#98A59D` | `#3F485A` | Form input borders |
| `--accent-amber` | `#F5A623` | `#F5A623` | Primary CTA & active indicator |
| `--accent-amber-deep` | `#B86E00` | `#FBBF24` | Focus ring & high-contrast accent |
| `--link-amber` | `#8A5200` | `#FBBF24` | Text links |
| `--status-success-bg / fg` | `#DDF0E3` / `#17502F` | `#123524` / `#6EE7B7` | Paid, Approved, Ready, Active |
| `--status-warn-bg / fg` | `#FFF3DA` / `#6B4A00` | `#33250B` / `#FCD34D` | Pending, Awaiting Approval, Low Stock |
| `--status-danger-bg / fg` | `#FCE8E6` / `#9A2A14` | `#3A1515` / `#FCA5A5` | Declined, Out of Stock, Errors |

### 1.3 Typography, Spacing & Surface Discipline
- **Font pairing:** `Archivo` (`--font-display`, weights 600/700) for compact headings & numeric KPIs (`tabular-nums`), `Hanken Grotesk` (`--font-sans`, weights 400/500/600) for clean UI copy.
- **Heading scale:** Standardize staff page `<h1>` to `text-[28px] sm:text-[32px] leading-[1.12] tracking-[-0.015em]` (replacing oversized `40px` headers) and panel `<h2>` to `text-[18px] sm:text-[20px]`.
- **Radius & borders:** `8px` (`rounded-lg`) for panels and dialogs, `6px` (`rounded-md`) for inputs, buttons, and inner cards, `9999px` only for status chips and compact filter tabs.
- **Tables:** Single shared `.shop-table` primitive across all modules (including `invoices/show.blade.php`).
- **Modals & Toasts:** Native `<dialog class="shop-dialog">` for all dialogs and confirmations (no browser `confirm()`), unified toast system without duplicate inline flash banners.
- **Motion:** Subtle `120–180ms` transitions, respecting `@media (prefers-reduced-motion: reduce)`.

---

## 2. Phased Implementation Plan

### Phase 6A — Critical Bug Fixes & Business Workflow Connections (Backend + Views)
1. **Fix intake customer validation (`WF-01`)** — `app/Http/Controllers/RepairTicketController.php`, `resources/views/staff/intake.blade.php`
   - Require `customer_id` when `customer_mode === 'existing'` so blank customer records cannot be created.
   - Add clear selected-customer confirmation pill & validation error highlight.
2. **Streamline Walk-in Intake around actual shop sequence (`WF-02`)** — `resources/views/staff/intake.blade.php`
   - Make customer selection/creation & device + previous-repair-history capture crisp and linear.
   - Collapse optional pre-approved initial estimate under an expandable "Optional initial estimate (only if pre-quoted)" toggle so standard walk-ins cleanly start at `Pending Diagnosis`.
3. **Fix Technicians Workload & Unassigned Queue (`WF-04`)** — `app/Http/Controllers/TeamReportController.php`, `app/Http/Controllers/RepairTicketController.php`, `resources/views/staff/technicians.blade.php`, `resources/views/staff/repairs.blade.php`
   - Exclude `Declined / Closed` from active/open repair counts.
   - Add an `Unassigned` filter pill on `repairs.blade.php` and link the `Unassigned tickets` KPI card on `technicians.blade.php` directly to `/repairs?status=unassigned`.
   - Allow Administrators to quick-assign a technician directly from `repairs.blade.php` / `repairs/show.blade.php` without hunting inside the inspection form.
4. **Role-Scoped & Actionable Notifications (`WF-05`)** — `app/Providers/AppServiceProvider.php`, `app/Http/Controllers/AdminController.php`, `resources/views/staff/notifications.blade.php`
   - Scope unread notification badge counts and notification list queries by user role (Technician sees assigned tickets, Cashier sees pickup/payment alerts, Inventory sees low-stock alerts, Admin/Manager sees all).
   - Add clickable action links (`Open ticket` / `Open payment` / `View parts`) on every notification row.
5. **Fix Cashier Queue Counter & Consolidate Duplicate Tabs (`WF-06`)** — `app/Http/Controllers/InvoiceController.php`, `resources/views/staff/invoices.blade.php`
   - Update `Payment queue` count to reflect total actionable counter items (`awaitingPaymentCount + awaitingReleaseCount`) with clear visual separation between `Collect Payment` and `Release Device`.
   - Consolidate duplicate `Payment History` and `Receipts` into `Payment History & Receipts` (keeping `?tab=receipts` working as an alias for backwards compatibility).

### Phase 6B — Design System & Theme Parity (CSS + Layout + Navigation)
1. **Complete Dark/Light Theme System (`UX-19`)** — `resources/css/app.css`, `resources/views/layouts/staff.blade.php`, `resources/views/portal/track.blade.php`, `resources/views/partials/skeleton-head.blade.php`, `resources/views/partials/toast.blade.php`
   - Add `[data-theme="dark"]` & `meta[name="color-scheme"]` theme toggle in the staff topbar and customer portal header, synced with `localStorage` (`color-scheme`).
   - Convert hardcoded light-only backgrounds/borders/text in `app.css` and Blade components to semantic CSS custom properties so dark and light modes are equally crisp and AA-accessible.
2. **Navigation Simplification (`UX-01` – `UX-05`)** — `resources/views/layouts/staff.blade.php`
   - Simplify Technician sidebar: remove 6 redundant `repairs.index?status=` links; keep `Dashboard`, `Register Walk-in Repair`, `My Repairs`, `My Devices`, `Customers`, `Available Parts`, `Warranty`, `Customer Portal`.
   - Simplify Cashier sidebar: `Dashboard`, `Counter Queue`, `Payment History & Receipts`, `Warranty`, `Customer Portal`.
   - Remove duplicate `Notifications` and `Settings` sidebar items where they are already prominent in the topbar (keeping Admin's `System` section clean with `Users & Roles`, `Audit Trail`, `Backup & Restore`, and topbar `Notifications` + `Settings`), and add `Register Walk-in` for Admin.
3. **Typography & Table Standardization (`UX-18`)** — `resources/css/app.css`, `resources/views/invoices/show.blade.php`, `resources/views/staff/*.blade.php`
   - Normalize `<h1>` sizing (`text-[28px] sm:text-[32px]`), refine panel headers, add `.chip.dc` for `Declined / Closed`, and convert `invoices/show.blade.php` line-items table to `.shop-table`.

### Phase 6C — Workbench, Dashboard & Customer Portal UX Overhaul
1. **Unify Repair Workbench & Simplify Ticket Drawer (`UX-10`, `UX-11`, `UX-12`, `WF-03`)** — `resources/views/repairs/show.blade.php`, `resources/views/partials/ticket-drawer.blade.php`, `app/Services/RepairTicketService.php`
   - Add a **Guided Next-Step Banner** on `repairs/show.blade.php` showing the exact workflow stage and primary next action.
   - Remove `"Step 6"` / `"Step 10"` / `"Step 11"` internal spec numbering from `repairs/show.blade.php` and `invoices/show.blade.php`.
   - Add live subtotal/total calculation in the Quotation builder, keep `quoteFormOpen` / `addPartOpen` open on validation errors, and prevent manual status jump to `Awaiting Approval` without a quotation.
   - Add printable `Customer Slip`, `Job Order`, and `Device Tag` directly on `repairs/show.blade.php`, and streamline `ticket-drawer.blade.php` into a fast quick-view preview without duplicate/partial upload forms.
2. **Role Dashboards Refinement (`UX-06` – `UX-09`)** — `resources/views/staff/dashboard.blade.php`, `app/Http/Controllers/DashboardController.php`
   - Technician dashboard: show `Next step` cue per ticket and include `Payment` status column for consistency with `repairs.blade.php`.
   - Admin/Manager dashboard: make Technician Workload rows link directly to technician profiles/repairs, tighten spacing & visual hierarchy.
   - Cashier dashboard: clearer `Collect Payment` vs `Ready for Handover` cards, search clear link, cleaner status badges.
   - Inventory dashboard: add `Scan Barcode / QR` and `Add Part` quick actions + recent stock movements.
3. **Customer Portal Transparency (`UX-20`, `UX-21`, `UX-22`)** — `resources/views/portal/track.blade.php`
   - Show itemized quotation breakdown (`identified_problem`, `recommended_repair`, `parts_cost`, `labor_cost`, `service_fee`, `discount`, `revision_reason`) so walk-in customers understand what they are approving.
   - Remove fake SVG cartoon photos for un-uploaded stages; show honest `"Pending photo"` placeholders and only enlarge real uploaded photos.
   - Replace hardcoded demo ticket buttons on `/track` with clear repair-slip instructions.
4. **Modals, Confirmations & Duplicate Controls Cleanup (`UX-14` – `UX-17`)**
   - Replace warranty claim pill flood with a `<select>` in `staff/warranty.blade.php`.
   - Remove duplicate `Record purchase` button in `staff/suppliers.blade.php`.
   - Remove duplicate inline flash banners in `staff/users.blade.php` and `staff/backup.blade.php`.
   - Replace native `window.confirm()` on destructive actions (`users.blade.php`, `repairs/show.blade.php`) with accessible `<dialog>` confirmation modals.

---

## 3. Verification & Acceptance Plan (Phase 7)

After implementation, run:
1. Full automated test suite (`php artisan test --compact`), updating any test assertions affected by intentional UI copy improvements and adding new tests for:
   - Intake validation guard when `customer_mode=existing` with empty `customer_id`.
   - Role-scoped notifications visibility (`Technician`, `Cashier`, `Inventory Staff`, `Administrator`).
   - `Declined / Closed` exclusion from Technician active workload counts.
   - Admin unassigned-tickets filter and quick technician assignment.
   - Customer portal itemized quotation breakdown rendering and absence of fake SVG photo triggers.
2. Asset build (`npm run build`), Pint formatting (`vendor/bin/pint --format agent`), and `avoid-ai-design` scan.
3. Live browser/HTTP end-to-end validation across separate accounts (**Admin**, **Cashier**, **Technician**, **Customer Portal**) walking through: intake -> previous history -> diagnosis -> quotation v1 -> approval -> parts -> ready for pickup -> notification -> cashier payment -> official receipt -> release -> warranty -> declined quotation blocking.
