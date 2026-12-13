# 02 — Chapter-by-Chapter Documentation Audit

**Source document:** `Capstone-Documents/REPAIRLINK_FINAL_DOCUMENT.docx` (extracted read-only to a temporary folder; the original was not modified).
**Coverage:** all 663 text blocks, 6 tables, 63 embedded images (13 diagrams and charts were inspected visually; screenshots were spot-checked).
Status marks are defined in [01-SYSTEM-FEATURES.md](01-SYSTEM-FEATURES.md#status-legend-used-across-all-audit-files). Evidence paths are relative to the project root.

> **Note on the folder name:** the brief says `capstone-documents/`; the actual folder is `Capstone-Documents/` (capital C).

---

## Front matter / document-wide

| ID | Section | Document states | Actual / evidence | Status | Recommended correction |
|---|---|---|---|---|---|
| G-01 | Whole document | No Word heading styles are used | All headings are plain paragraphs, so Word cannot generate a Table of Contents, List of Figures or List of Tables | ⚠️ | Apply Heading 1–3 and Caption styles, then insert an automatic TOC, LOF and LOT |
| G-02 | Title vs. definitions | Title: "…Platform **with QR Code Tracking**". 1.7.18: "…parts management platform **with barcode tracking**". Context diagram: "(with Code 128 Barcode)" | QR is used **only** on the intake receipt to open customer tracking ([QrCodeService.php](../app/Services/QrCodeService.php)). Parts use **Code 128** barcodes ([BarcodeService.php:31](../app/Services/BarcodeService.php#L31)) | ⚠️ | Keep one product description everywhere. Suggested: "…with QR Code Repair Tracking and Barcode-Based Parts Inventory", or keep the title and define precisely what "QR Code Tracking" covers in 1.5 and 1.7 |
| G-03 | Product name | "REPAIRLINK" throughout | The UI brand is **"iRepairLink"** (landing header and footer, `welcome.blade.php`) | ⚠️ | State once (1.1 or 1.7) that the deployed interface brand is "iRepairLink" |
| G-04 | Domain | 3.8.5: `irepairs.shop`. 4.4.1: `irepair.shop` | Not present in code (`.env.production.example` uses a placeholder) | ❌ | Use one correct domain in both places |
| G-05 | Numbering | 1.6.1–1.6.12 then **1.7.13–1.7.23**. Chapter III jumps 3.4 → **3.8.1**. Tables start at **Table 3**. "Figure XX (09)–(19)" placeholders. "Table 10.1" | — | ❌ | Renumber 1.6.13–1.6.23, insert or renumber 3.5–3.9, number tables from 1, replace every "Figure XX" with a real number |
| G-06 | Placement of References | References appear **between Chapter IV and Chapter V** | — | ❌ | Move References after Chapter V (before the Appendices) |

## Chapter I — Introduction

| ID | Section | Document states | Actual / evidence | Status | Recommended correction |
|---|---|---|---|---|---|
| C1-01 | 1.1 Background | Customers send inquiries, track by reference, approve/decline, get email updates. Staff record intake → warranty. 5 staff roles | Confirmed (see 01 §3.2–3.7) | ✅ | — |
| C1-02 | 1.1 Background | "Each registered part has a printed barcode label that staff scan…" | Confirmed: Code 128 labels, lookup-only scan ([InventoryController.php:191](../app/Http/Controllers/InventoryController.php#L191)) | ✅ | — |
| C1-03 | 1.1 Background (DTI statistics) | 1,246,373 establishments, 99.63%, 90.43%; 400-MSME survey, 23%, 51% | ❓ External figures; cannot be verified from the code | ❓ | Re-check against the DTI pages before final submission |
| C1-04 | 1.2 SOP ↔ 1.3 Objectives | Five specific problems map one-to-one onto five objectives | Logical chain is sound (see [03](03-OBJECTIVES-TRACEABILITY.md)) | ✅ | — |
| C1-05 | 1.3.2.1 | Inquiry module records website inquiries, staff reply in a thread, converts to a repair using existing customer details | Confirmed ([InquiryController.php:532](../app/Http/Controllers/InquiryController.php#L532), `InquiryIntakeCustomerResolutionTest`) | ✅ | — |
| C1-06 | 1.3.2.4 | "Seven-day warranty" | Default 7 days, but **configurable 1–730 days** in Settings ([AdminController.php:674](../app/Http/Controllers/AdminController.php#L674), `warranty_days`) | ⚠️ | "a warranty (seven days by default, adjustable by the administrator)" |
| C1-07 | 1.4.5 | Online payment and SMS remain for future work | Correct: no payment gateway, no SMS code | ✅ | — |
| C1-08 | 1.5.1 Scope | Public site with services and location map; inquiries with optional photos; reopening conversations with an emailed verification code | Confirmed. Also possible through a private conversation link ([routes/web.php](../routes/web.php) `inquiry.conversation`) | ✅ | — |
| C1-09 | 1.5.1 Scope | "track their repairs using a reference number or the QR code" | Confirmed, but only the **repair-order reference (REP-…)** works; per-device job numbers (JOB-…) are rejected ([CustomerPortalService.php:23](../app/Services/CustomerPortalService.php#L23)) | ⚠️ | Say "the repair order's tracking reference (printed on the intake receipt)" |
| C1-10 | 1.5.1 Scope | Device release "documented through identity confirmation **and the recipient's signature**" | Identity confirmation is **required**; signature is **optional** ([InvoiceController.php:240-242](../app/Http/Controllers/InvoiceController.php#L240)). Multi-device order release has no signature field at all ([RepairOrderController.php:114](../app/Http/Controllers/RepairOrderController.php#L114)) | ❌ | "…through a required identity confirmation, the recipient's name and an optional signature" |
| C1-11 | 1.5.1 Scope | Notifications for status changes, ready-for-pickup, payments, replies, low stock | Confirmed (`app/Listeners/Handle*.php`) | ✅ | — |
| C1-12 | 1.5.1 Scope | "configurable module permissions, user management, role-specific dashboards, reports with CSV export, global search, audit trail, service and review management, shop and email settings, database backup and restoration" | All confirmed | ✅ | Add: audit-trail CSV export, forgot-password, off-site email backup and landing-page content management (see C1-13) |
| C1-13 | 1.5.1 Scope | — | ➕ Not described: (a) **landing-page content management** (services catalogue with price ranges and turnaround, business hours, maps, social links, warranty/payment text); (b) **multi-device order-level payment and release receipts**; (c) **customer review photos**; (d) **forgot-password email reset**; (e) **staff scan box also opens repair orders and job tickets**; (f) **PSGC address autocomplete** (only partly mentioned) | ➕ | Add one sentence per item to the Scope, or list them under "Supporting features" |
| C1-14 | 1.5.2 Limitations | No camera scanning; no QR labels for parts; reorder does not generate POs | Confirmed (no camera API in code; `requestReorder` only flags) | ✅ | — |
| C1-15 | 1.5.2 Limitations | Operates in a local environment, not deployed | Consistent with 3.8.5, but **contradicted by the Gantt chart** text "Local deployment on the shop's server … August 23" (4.3.2) | ⚠️ | Align 4.3.2 (see C4-12) |
| C1-16 | 1.5.2 Limitations | — | Missing limitations that the code enforces: **full payment only** (no partial or down payments, [InvoicePaymentService.php:301](../app/Services/InvoicePaymentService.php#L301)); emails are sent synchronously (slow SMTP delays the page); uploaded files are not included in database backups | ➕ | Add these three limitations |
| C1-17 | 1.6.1 Administrator | "can perform all other functions" | Mostly true, but the admin **cannot claim** jobs (claim is technician-only, [RepairTicketPolicy.php:118](../app/Policies/RepairTicketPolicy.php#L118)) and can edit invoice items only before approval | ⚠️ | "…can perform almost all functions, subject to the system's workflow rules" |
| C1-18 | 1.6.5 Cashier | Records payments, receipts, releases, warranty claims | Confirmed. The cashier also **responds to inquiries** and **converts rejected claims to paid orders** | ⚠️ | Add both duties |
| C1-19 | 1.6.21 Technician | "receives devices, diagnoses…" | Confirmed. Technicians also have **Inquiries** access by default ([RolePermission.php:11](../app/Models/RolePermission.php#L11)) | ⚠️ | Mention inquiry access or say it is configurable |
| C1-20 | 1.6.20 Shop Manager | "does not change stock, perform repairs, or collect payments" | Confirmed by policies (PartPolicy, RepairTicketPolicy::performRepair, InvoicePolicy) | ✅ | — |
| C1-21 | 1.7.22 Warranty | "seven-day coverage" | See C1-06 | ⚠️ | Same correction |

## Chapter II — Review of Related Literature

| ID | Section | Document states | Actual / evidence | Status | Recommended correction |
|---|---|---|---|---|---|
| C2-01 | 2.1–2.2 citations vs reference list | Cites **Colastre et al. (2025), Yu et al. (2025), Lanuzo (2023), Atakay et al. (2021), Chennamsetty (2024), Dewi et al. (2021), Takeanngam et al. (2026), Yaqin et al. (2024)** | **None of these 8 works appears in the References list** | ❌ | Add full APA entries for all 8, or remove the citations |
| C2-02 | Reference list vs text | Lists **Elec et al. (2025), Indrayana & Prajoko (2025), Juanir et al. (2026), Kinasih & Sidhimantra (2026), Liliana et al. (2023), Mia et al. (2024), Pascual et al. (2025), Pratama et al. (2025), Tanaman et al. (2023), Teo & Aman (2021), Zaimah & Devi (2026)** | **These 11 entries are never cited** in the body | ❌ | Either write them into Chapter II (they fit the implementation better: barcode inventory, warranty claims, RBAC, smartphone repair) or delete them. APA requires every reference to be cited |
| C2-03 | Umar et al. (2025) | In text "Umar et al." | The reference has two authors (Umar & Ahnafi) | ⚠️ | APA 7: "Umar and Ahnafi (2025)" |
| C2-04 | Literature focus | QR literature (Takeanngam, Yaqin) is used to justify **parts** scanning | Parts use **Code 128 barcodes**; QR is only for customer tracking | ❌ | Use the uncited barcode studies (Elec et al.; Indrayana & Prajoko) for parts scanning, and keep the QR studies for the intake-receipt tracking link. Verify their content first; this audit did not read those papers |
| C2-05 | Dewi et al. synthesis | "separation of access by role for administrators, technicians, and customers" | Customers have **no accounts or roles**; the five roles are all staff | ❌ | "…for administrators, shop manager, technicians, inventory staff and cashiers, while customers use public pages verified by reference number" |
| C2-06 | Umar, Dhonni, Chennamsetty syntheses | "real-time repair status updates", "real-time status tracking" | Status changes appear on the next page load and by synchronous email; only inquiry chat polls. No push or websocket channel | ⚠️ | Use "up-to-date status tracking and automatic email updates" |
| C2-07 | Tense | "The proposed system … will follow", "will keep track" | The system is already built | ⚠️ | Change to past or present tense |
| C2-08 | Coverage gaps | No literature on **warranty claims**, **role-based access control**, **customer reviews** or **payment recording** | The uncited Liliana (warranty), Kinasih and Zaimah (RBAC) and Pratama (repair satisfaction) entries cover these | ⚠️ | Add them, plus a short **Synthesis** paragraph that ends Chapter II |
| C2-09 | Reference details (DOIs, volumes) | — | ❓ Not verified online in this audit | ❓ | Check each DOI resolves before submission |

## Chapter III — Research Methodology

| ID | Section | Document states | Actual / evidence | Status | Recommended correction |
|---|---|---|---|---|---|
| C3-01 | 3.1, 3.8.1 | Data gathered "as described in Sections 3.4 and 3.5"; testing "described in Section 3.9" | **Sections 3.5–3.7 and 3.9 do not exist.** No data-gathering instrument, procedure, number of respondents, or analysis method is described | ❌ | Add: 3.5 Data Gathering Instruments (interview guide), 3.6 Data Gathering Procedure, 3.7 Data Analysis (e.g., thematic coding), 3.9 Testing / Evaluation Method; or fix the cross-references |
| C3-02 | 3.3 Respondents | Owner/manager, technicians, customers | 1.1 also says **staff** were interviewed; number and selection of respondents are not stated | ⚠️ | State how many of each were interviewed and how they were chosen |
| C3-03 | 3.4 | "develop, test, and **deploy** each module in increments" | Not deployed (3.8.5) | ❌ | Remove "deploy" or say "set up locally" |
| C3-04 | Figure 1 | "Deployement Phase" | Spelling | ⚠️ | "Deployment Phase" |
| C3-05 | 3.8.1.1–3.8.1.6 | Data requirements (inquiry, customer, ticket, staff, parts, quotation/payment) | Match the schema (01 §4). Omitted: requested service on inquiry, multiple customer addresses, intake inspection checklist, order-level payment/release | ⚠️ | Optional: add the omitted items |
| C3-06 | 3.8.2 | Laravel, MySQL, Blade, Tailwind, Alpine; keyboard-type scanner | Confirmed | ✅ | — |
| C3-07 | 3.8.3 | "The diagnosing technician or the administrator prepares the quotation… Shop Manager assigns technicians" | Confirmed ([RepairTicketPolicy.php:56](../app/Policies/RepairTicketPolicy.php#L56)); technicians may also **claim** | ✅ | — |
| C3-08 | 3.8.3 | "fourteen internal statuses … eight-stage tracking timeline" | Confirmed ([RepairTicket.php:106](../app/Models/RepairTicket.php#L106), [:148](../app/Models/RepairTicket.php#L148)) | ✅ | Consider adding a status table as an appendix |
| C3-09 | 3.8.3 | Three sprints; source tracked on GitHub | ❓ Git history has commits on 2026-08-21/24 and then from 2026-12-03 onward ("Snapshot current iRepairLink…"); the sprint dates cannot be confirmed from the repository | ❓ | Keep, but do not cite the repository as evidence of the sprint dates |
| C3-10 | 3.8.4 | PHPUnit tests were run | Confirmed; the counts are outdated (see C4-34) | ⚠️ | Update the numbers |
| C3-11 | 3.8.6 Reviewing Phase | "Upon the deployment of the system, the reviewing process began…"; repeats every phase and lists "QR code scanning" as a design feature | System is **not deployed**; parts scanning is **barcode** | ❌ | Rewrite: review with the client happened after the local demonstration (Nov 30) and drove the December revisions. Drop the repeated phase summary |

## Chapter IV — Presentation, Analysis, and Discussion

### 4.0 – 4.2 Design specification and proposed system

| ID | Section | Document states | Actual / evidence | Status | Recommended correction |
|---|---|---|---|---|---|
| C4-01 | 4.0 | Laravel 13, PHP 8.4.1+, Tailwind v4, Alpine, Vite 8, MySQL | Confirmed (01 §1) | ✅ | — |
| C4-02 | 4.0 | Run "using the Brave Origin browser on Windows 11" | ❓ Environment claim | ❓ | — |
| C4-03 | 4.2 | "When a device is received, a **job order** is created and the customer is given a reference number" | A **repair order** (one reference) is created with **one job ticket per device** | ⚠️ | Use "repair order" and "job ticket" consistently (as in 1.7.17) |
| C4-04 | 4.2 | "The **assigned** technician or administrator prepares an itemized quotation" | The **diagnosing** technician (any technician on an unassigned device) prepares the first estimate; assignment happens **after** approval. Only revisions need the assigned technician ([RepairTicketPolicy.php:56-80](../app/Policies/RepairTicketPolicy.php#L56)) | ❌ | "The diagnosing technician or the administrator prepares…; after approval, the job is claimed by or assigned to a repair technician" |
| C4-05 | 4.2 | "When new stock arrives, … scan the code …, select stock-in, and record the quantity" | Supplier deliveries are normally recorded as **Supplier purchases** (updates cost, price and stock, duplicate-receipt guard: [InventoryService.php:171](../app/Services/InventoryService.php#L171)). The scan path supports `in` (needs unit cost), `manual_in`, `out`, `damaged`, `returned`, `adjustment` ([InventoryController.php:263](../app/Http/Controllers/InventoryController.php#L263)) | ⚠️ | Explain both paths: deliveries through Supplier Purchases; scan → select movement for other changes |
| C4-06 | 4.2.1 Figure captions | Figures 2–7 are titled "Main-System **Dashboard**", "Admin **Dashboard**", "Cashier **Dashboard**"… | The figures are **flowcharts** | ❌ | Rename: "Figure 2. Overall Repair Workflow Flowchart", "Figure 3. Administrator Flowchart", etc. |
| C4-07 | 4.2.1 → 4.2.3 | Heading **4.2.2** missing; the Context Diagram (Fig. 8) sits under 4.2.1 Flowcharts | — | ❌ | Insert "4.2.2 Context Diagram" |
| C4-08 | 4.2.4 ERD text | `monthly_revenues` "store the figures used in reports" | Table **dropped**; income is computed from paid invoices (`2026_12_12_173448_drop_monthly_revenues_table`) | ❌ | Remove it from the text and the ERD |
| C4-09 | 4.2.4 ERD text | "System notifications are triggered by repair tickets" | Also triggered by inquiries, customer messages, payments and low stock (`app/Listeners`) | ⚠️ | Broaden the sentence |
| C4-10 | 4.2.5 Use case text | Shop Manager sentence is ungrammatical ("assigns technicians, and the audit trail and system notifications") | — | ⚠️ | "…assigns technicians, reviews the audit trail and notifications, and views reports" |
| C4-11 | Diagrams in general | — | See [04-DIAGRAM-AUDIT.md](04-DIAGRAM-AUDIT.md) for every diagram finding | — | — |

### 4.3 Project management

| ID | Section | Document states | Actual / evidence | Status | Recommended correction |
|---|---|---|---|---|---|
| C4-12 | 4.3.2 Gantt text | "Local deployment **on the shop's server** was performed on August 23" | Contradicts 1.5.2 and 3.8.5 (local developer machine, not deployed at the shop) | ❌ | "Local development environment set up on August 23" |
| C4-13 | Gantt (Fig. 13) | Rows "**QR** scanner integration" and "Handheld **QR** scanner testing" | Hardware and code are a **barcode** (Code 128) scanner | ❌ | Rename to "barcode scanner" |
| C4-14 | Gantt (Fig. 13) | "Post-defense revisions and retesting" in December W1–W2 | Text says revisions came after the client demonstration, **before** the defense | ⚠️ | Align the label with the text |
| C4-15 | Tables 3–6 | Domain cost blank; Printing and Binding blank; totals marked "Partial" | Incomplete | ⚠️ | Fill in or explicitly mark as "to be determined" with a reason |
| C4-16 | Table 4 | ChatGPT and Claude AI listed as development software | Disclosure is appropriate, but check whether your institution requires an AI-use statement | ❓ | Add an AI-assistance disclosure statement if your college requires one |
| C4-17 | Table 3 | Bluetooth wireless scanner | The inventory flowchart says "(USB)" | ⚠️ | Use one connection type (both work as keyboard input) |

### 4.4 – 4.5 System implementation and setup

| ID | Section | Document states | Actual / evidence | Status | Recommended correction |
|---|---|---|---|---|---|
| C4-18 | 4.4.2.1 Hardware | "Camera: 8 MP smartphone camera" | The system has **no camera scanning**. A camera is only useful for taking device/review photos to upload and for customers scanning the intake QR with their own phone | ⚠️ | Add a "Purpose" column, or move the camera to client-side requirements |
| C4-19 | 4.4.2.2 Software | "SQLite / MySQL" | MySQL is the default; the **silent SQLite fallback has been removed** ([config/database.php:20](../config/database.php#L20)); SQLite is used only by the automated tests (in-memory) | ⚠️ | "MySQL 8.0+ (SQLite in-memory for automated tests only)" |
| C4-20 | 4.4.2.2 Software | Node.js "22.13 or later" | Vite 8 requires `^20.19.0 \|\| >=22.12.0` | ⚠️ | "Node.js 20.19+ or 22.12+" |
| C4-21 | 4.4.2.3 Human resources (Technician) | Duties listed | Confirmed. Missing: inquiry access (default on) | ⚠️ | Add it |
| C4-22 | 4.4.2.3 Human resources (Inventory Staff) | "Repair work, customer records and invoice collection are restricted by default" | Confirmed ([RolePermission.php:11](../app/Models/RolePermission.php#L11)) | ✅ | — |
| C4-23 | 4.4.2.3 Human resources (Cashier) | "cannot change invoice items, perform repairs or adjust stock" | Confirmed (InvoicePolicy `modifyItems` is admin-only; PartPolicy) | ✅ | — |
| C4-24 | 4.4.2.3 Human resources (Customer) | Portal: inquiries, conversations, tracking, photos, messages, quotations | Confirmed. Also: ratings/reviews with photos | ⚠️ | Add reviews |
| C4-25 | 4.5 | "Laravel **13.40.0**" | Installed **13.46.0** (`composer.lock`) | ❌ | Update the version |
| C4-26 | 4.5 | "Middleware and access policies restrict modules and individual records" | Confirmed (`EnsureUserIsActive`, 6 policy classes, `hasModuleAccess`) | ✅ | — |
| C4-27 | 4.5 | "each device is initially unassigned. An eligible technician can **claim a device, diagnose its problem and prepare a quotation**. After customer approval … the assigned technician can proceed" | **Order is wrong.** Claiming is only possible **after** approval, in status *Awaiting Technician Assignment* ([RepairTicketPolicy.php:118](../app/Policies/RepairTicketPolicy.php#L118); [RepairTicketService.php:848](../app/Services/RepairTicketService.php#L848)) | ❌ | "Any technician can diagnose an unassigned device and prepare the estimate. After the customer approves, a technician claims the job or the manager/administrator assigns it" |
| C4-28 | 4.5 | "An **administrator** can transfer an approved repair" | **Shop Manager or Administrator** can assign/transfer ([RepairTicketPolicy.php](../app/Policies/RepairTicketPolicy.php) `assignTechnician`) | ⚠️ | Add the Shop Manager |
| C4-29 | 4.5 | "Supplier purchases … increase stock and update selling prices. Default markup is 10 percent" | Confirmed ([ShopSetting.php:171](../app/Models/ShopSetting.php#L171)) | ✅ | — |
| C4-30 | 4.5 | "The local application can select a **fallback database** if the MySQL connection fails" | **Removed.** A down MySQL now fails loudly ([config/database.php](../config/database.php)) | ❌ | Delete the sentence |
| C4-31 | 4.5 | "scheduled backups can preserve database records. Uploaded files must be backed up separately" | Confirmed: backups cover the database only. Off-site backup is **by email** (the S3 option is being removed in the current uncommitted changes) | ✅ | Mention "off-site copy by email" |
| C4-32 | 4.5 | System Settings controls "shop information, warranty days, reorder levels, default markup, notifications and mail configuration" | Confirmed; also controls **landing-page content** (hours schedule, maps, social links, warranty/payment text) | ⚠️ | Add the landing-page fields |
| C4-33 | 4.5 | "Account settings … does not require a separate migration" | True: no account-specific migration | ✅ | — |

### 4.5.1 Testing activities

| ID | Section | Document states | Actual / evidence | Status | Recommended correction |
|---|---|---|---|---|---|
| C4-34 | Table 9 | **99 tests, 99 passed, 1,262 assertions** (run 2026-11-30) | Run during this audit (2026-12-13, working tree): **311 tests, 309 passed, 2 skipped (MySQL-only), 3,677 assertions, 0 failures** | ❌ (outdated) | Re-run `php artisan test` on the final commit and report its exact numbers, date and commit hash. Report skipped tests separately |
| C4-35 | Table 9 | "11 personal password tests … cover … **token rotation**" | `AccountSettingsTest` has **7** tests, only **4** of which test the user's own password change. Own-password change does **not** rotate tokens (see C4-62) | ❌ | Correct the count and remove "token rotation" for self-service changes |
| C4-36 | Table 10 | Test IDs A02–A64 with assertion counts | ❓ These IDs do not exist in the test code; per-test assertion counts cannot be traced | ❓ | Add an appendix that maps each ID to its PHPUnit class::method |
| C4-37 | Table 10.1 | 13 browser checks = "32 scenarios" | Arithmetic is consistent (5+5+5+5+4+8×1 = 32). ❓ Not reproducible from the repository (no browser test scripts are committed) | ❓ | Attach the browser test script or log as an appendix |
| C4-38 | Table 11 | M03 "Supplier order and inspection … **Passed**" | The case documents a missing feature, so "Passed" is misleading | ⚠️ | Mark the status as "Gap confirmed" or "N/A: not implemented" |
| C4-39 | Table 11 vs 4.5.3 / Ch. V | M08 External transmission and M09 MySQL recovery = Passed | Figure 32 says "Actual backup recovery **requires separate verification**"; 5.3 says email delivery still has to be configured and tested | ⚠️ | Make these statements agree: either recovery and email were verified (cite M08/M09) or they were not |
| C4-40 | 4.5.1 | "No application changes were required" after the browser tests | ❓ Git shows many commits after Nov 30 | ❓ | Limit the claim to the browser-test scope |

### 4.5.2 Installation process

| ID | Section | Document states | Actual / evidence | Status | Recommended correction |
|---|---|---|---|---|---|
| C4-41 | Figure 16 | "Although the root project declares **PHP 8.3**, some locked dependencies require PHP 8.4.1" | `composer.json` declares **`^8.4.1`** | ❌ | "The project requires PHP 8.4.1 or later" |
| C4-42 | Figures XX (09–19) | Commands shown as captions with placeholder numbers | Commands are correct for this project (`/staff-portal`, `migrate --seed`, `storage:link`, `npm ci`, `npm run build`, `schedule:work`) | ⚠️ | Number the figures; format the commands as code blocks |
| C4-43 | Figure XX (19) | "A queue worker is needed only for workflows that queue jobs" | No queued jobs or listeners exist; mail is sent synchronously | ⚠️ | "No queue worker is required" |

### 4.5.3 User interface manual (screenshots)

| ID | Section | Document states | Actual / evidence | Status | Recommended correction |
|---|---|---|---|---|---|
| C4-44 | Figure 54 Landing page | Nav: Services, **Why choose us**, **Workflow**, Track repair, Reviews, Questions | Current nav: Services, **How it works**, Reviews, Questions, Track repair, Send inquiry. `welcome.blade.php` was last changed **2026-12-13 05:56**, after the screenshots were embedded (2026-12-12 20:55) | ❌ (outdated) | Re-capture the landing page |
| C4-45 | Figures 22–56 | Staff screenshots | ⚠️ The Blade design-system rollout (commits on 2026-12-12) and the backup page changes (uncommitted) post-date or coincide with the screenshots. Figure 32 (Backup) will show S3 options that the working tree removes | ⚠️ | Re-capture Backup (Fig. 32) after committing; spot-check every other screen against the final build |
| C4-46 | 4.5.3 | Missing screens | ➕ No screenshots of: inquiry submission form, customer review form, services management, customer reviews moderation, warranty claim detail (inspection/QC), repair order page with multi-device payment, intake receipt with QR, forgot-password | ➕ | Add the screens that match the objectives (at least the intake receipt with QR, since the title names QR tracking) |
| C4-47 | Figure 41 | "The technician can … record the customer's decision" | Manager and Admin can also record it ([RepairTicketPolicy.php:83](../app/Policies/RepairTicketPolicy.php#L83)) | ⚠️ | Add the other roles |

### 4.5.4 Source code excerpts

| ID | Excerpt | Document shows | Actual source | Status | Recommended correction |
|---|---|---|---|---|---|
| C4-48 | AuthController::login | `Auth::attempt([... 'is_active' => true], $remember)` | Matches ([AuthController.php:61](../app/Http/Controllers/AuthController.php#L61)) | ✅ | — |
| C4-49 | RolePermission::isAllowed | cache check | Matches ([RolePermission.php:93](../app/Models/RolePermission.php#L93)) | ✅ | — |
| C4-50 | InquiryService::storePrivateAttachment | `storeAs('inquiry-attachments', …, 'local')` | Matches ([InquiryService.php:477](../app/Services/InquiryService.php#L477)) | ✅ | — |
| C4-51 | RepairTicketService::registerIntake | `DB::transaction(...)` | Matches ([RepairTicketService.php:97](../app/Services/RepairTicketService.php#L97)) | ✅ | — |
| C4-52 | RepairTicketService::assignTechnician | reason message | Matches ([RepairTicketService.php:874](../app/Services/RepairTicketService.php#L874)) | ✅ | — |
| C4-53 | **CustomerPortalService::lookupTicket** | `->whereRaw('UPPER(ticket_number) = ?', …)` | **Method does not exist.** The real lookup is `findReference()`, which matches the **repair order `reference_number`** and rejects `JOB-` numbers ([CustomerPortalService.php:23](../app/Services/CustomerPortalService.php#L23)) | ❌ | Replace the excerpt with `findReference` |
| C4-54 | Part::calculateSellingPrice | rounding formula | Matches ([Part.php:85](../app/Models/Part.php#L85)) | ✅ | — |
| C4-55 | InventoryService::adjustStock | `lockForUpdate` | Matches ([InventoryService.php:248](../app/Services/InventoryService.php#L248)) | ✅ | — |
| C4-56 | StockCountService::finalizeCount | `$delta = $item->counted_quantity - $lockedPart->stock_quantity;` | Actual: `$delta = $item->counted_quantity - $item->system_quantity;` ([StockCountService.php:140](../app/Services/StockCountService.php#L140)). The variance is measured against the **snapshot taken at count time**, not live stock | ❌ | Update the excerpt and the explanation |
| C4-57 | Low-stock event | `event(new LowStockDetected(...))` | Matches ([InventoryService.php:331](../app/Services/InventoryService.php#L331)) | ✅ | — |
| C4-58 | RepairTicketService::attachPart | message "Parts can only be used after customer approval of the active estimate." | **This string no longer exists.** Current guards: "Start or resume the repair before recording an installed part", "This part is not listed in the approved estimate…", quantity limit ([RepairTicketService.php:1480](../app/Services/RepairTicketService.php#L1480)) | ❌ | Replace with a current guard |
| C4-59 | InvoicePaymentService::recordPayment | `event(new PaymentRecorded(...))` | Now dispatched after commit: `DB::afterCommit(fn () => event(new PaymentRecorded(...)))` ([InvoicePaymentService.php:339](../app/Services/InvoicePaymentService.php#L339)) | ⚠️ | Update the excerpt (after-commit is worth explaining) |
| C4-60 | WarrantyService::createForReleasedTicket | `updateOrCreate`, `starts_at => now()` | Actual: `firstOrCreate`, start date = **release date**, stores `device_id` and `duration_days` ([WarrantyService.php:44](../app/Services/WarrantyService.php#L44)) | ❌ | Update the excerpt; `firstOrCreate` means an existing warranty is never overwritten |
| C4-61 | AccountController::updatePassword (rules) | `Password::min(8), 'max:72'` | Actual: `Password::defaults()` = **min 8 + letters + mixed case + numbers**; **no max:72** ([AccountController.php:27](../app/Http/Controllers/AccountController.php#L27), [AppServiceProvider.php:29](../app/Providers/AppServiceProvider.php#L29)) | ❌ | Update the excerpt and the description |
| C4-62 | AccountController::updatePassword (session) | "rotates the remember token, signs out the account's other sessions, records an audit entry, and regenerates the active session" | Actual: hashes, saves, **audits**, redirects. **No token rotation, no other-session sign-out, no session regeneration** ([AccountController.php:24-43](../app/Http/Controllers/AccountController.php#L24)) | ❌ | Correct the text, **or** flag it as an implementation gap to fix (the documented behaviour is the more secure one; see [05](05-REVISION-CHECKLIST.md) item P1-06) |
| C4-63 | AdminController::updateSettings | `abort_unless(... 'Settings' ...)`, `setValue('notification_channel', …)` | Matches ([AdminController.php:664](../app/Http/Controllers/AdminController.php#L664), [:821](../app/Http/Controllers/AdminController.php#L821)) | ✅ | — |

## Chapter V — Summary, Conclusion, Recommendations

| ID | Section | Document states | Actual / evidence | Status | Recommended correction |
|---|---|---|---|---|---|
| C5-01 | 5.1 | "all 99 automated tests passed with 1,262 assertions" | Outdated (see C4-34) | ❌ | Update with the final run |
| C5-02 | 5.1 | "recording stock-in, stock-out, damage, and other adjustments" by scanning | Confirmed; deliveries usually go through Supplier Purchases | ⚠️ | Mention supplier purchases |
| C5-03 | 5.2 | Benefits are "expected rather than established" | Appropriately hedged; consistent with 1.5.2 | ✅ | — |
| C5-04 | 5.3 | Future work: PO and receiving inspection, QR labels for parts, SMS, mobile app, online payment, longer evaluation | All confirmed absent in code | ✅ | Consider adding: partial/down payments, file backup, own-password session reset (if not fixed) |
