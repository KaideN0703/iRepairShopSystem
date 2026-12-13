# 04 — Diagram Audit

Diagrams were inspected visually from the images embedded in the DOCX. Figure numbers follow the manuscript.
Status marks are defined in [01-SYSTEM-FEATURES.md](01-SYSTEM-FEATURES.md#status-legend-used-across-all-audit-files).

| Figure | Diagram | Overall |
|---|---|---|
| 1 | Agile methodology | ⚠️ typo |
| 2 | Overall repair workflow flowchart | ⚠️ mostly correct |
| 3 | Administrator flowchart | ❌ wrong label |
| 4 | Cashier flowchart | ✅ correct |
| 5 | Technician flowchart | ⚠️ |
| 6 | Shop Manager flowchart | ⚠️ |
| 7 | Inventory Staff flowchart | ⚠️ |
| 8 | Context diagram | ⚠️ |
| 9 | Level-1 DFD | ❌ missing processes |
| 10 | ERD Part A | ❌ missing tables and columns |
| 11 | ERD Part B | ❌ dropped table shown, tables missing |
| 12 | Use case diagram | ⚠️ |
| 13 | Gantt chart | ❌ wrong labels |

---

## Figure 1 — Agile Methodology
| Finding | Status | Correction |
|---|---|---|
| "Deployement Phase" spelling | ⚠️ | "Deployment Phase" |

## Figures 2–7 — Flowcharts (shared issue)
All six are captioned "… **Dashboard**", but they are flowcharts. ❌ Rename them, e.g., "Figure 3. Administrator Process Flowchart".

## Figure 2 — Overall repair workflow
| Element in diagram | Implementation | Status | Correction |
|---|---|---|---|
| Inquiry or walk-in → register customer, device and history → create Repair Order | Matches ([RepairTicketService.php:83](../app/Services/RepairTicketService.php#L83)) | ✅ | — |
| Intake receipt with reference and QR; customer tracks at `/track` | Matches | ✅ | — |
| Diagnosis → itemised estimate → approved? | Matches | ✅ | — |
| Declined → "Return device unrepaired" | Matches (`Estimate Declined` is a return status); a declined estimate can also be **revised and re-sent** (`Estimate Declined → Awaiting Customer Approval`, [RepairTicket.php:175](../app/Models/RepairTicket.php#L175)) | ⚠️ | Add a "Revise estimate?" branch before return |
| Approved → assign (Manager/Admin) or technician claims | Matches the policy (claim only after approval) | ✅ | — |
| Repair → incomplete/new fault → On Hold / Waiting for Parts → revised quotation? | Matches | ✅ | — |
| — | Missing terminal outcomes: **Unrepairable** and **Cancelled** (Manager/Admin) | ⚠️ | Add both exits |
| Quality check → Ready for Pickup → cashier → full payment → receipt → release (optional signature) → warranty | Matches | ✅ | — |

## Figure 3 — Administrator flowchart
| Element | Implementation | Status | Correction |
|---|---|---|---|
| Input step reads "**Select Inventory Operation**" | Copy-paste error from Figure 7 | ❌ | "Select Administrative Module" |
| Six modules (users/RBAC, technicians/services/reviews, reports+CSV, audit+notifications, backup/restore, settings) | Match | ✅ | Optionally add the operational modules the admin can also use (intake, inventory, payment) or note "and all operational modules" |
| "Create, Update, **Deactivate** Users" | Correct: delete is blocked (`UserPolicy::delete` returns false) and deactivation is used | ✅ | — |
| "Create Local/Off-Site Backup" | Off-site = email only in the current working tree | ⚠️ | "Off-site (email)" |

## Figure 4 — Cashier flowchart
| Element | Implementation | Status |
|---|---|---|
| Eligible only when Ready for Pickup with approved quotation | `isEligibleForPayment` | ✅ |
| Full payment required; partial not allowed | [InvoicePaymentService.php:301](../app/Services/InvoicePaymentService.php#L301) | ✅ |
| Verify identity, optional signature, release activates warranty | [InvoiceController.php:240](../app/Http/Controllers/InvoiceController.php#L240), [InvoicePaymentService.php:516](../app/Services/InvoicePaymentService.php#L516) | ✅ |
| — | Not shown: multi-device **order-level** payment and release; inquiry replies; rejected-claim conversion | ➕ Optional additions |

## Figure 5 — Technician flowchart
| Element | Implementation | Status | Correction |
|---|---|---|---|
| Register walk-in or open assigned/claimable job → diagnose → estimate → approve → claim | Matches | ✅ | — |
| "Declined → Queue device for counter return" | Matches | ✅ | — |
| — | Missing: **warranty inspection, warranty repair and QC** (technician duties per 4.4.2.3 and Figure 52), and **inquiry replies** (technicians have Inquiries access by default) | ⚠️ | Add a "Warranty tasks" branch |

## Figure 6 — Shop Manager flowchart
| Element | Implementation | Status | Correction |
|---|---|---|---|
| "Display Authentication Error (rate-limited after 5 attempts)" | Correct (5 per email+IP, [AuthController.php:55](../app/Http/Controllers/AuthController.php#L55)), but only this one flowchart shows it | ⚠️ | Show it on all login flows or none |
| Workload and assignment, repairs/customers/reviews, read-only stock/billing, warranty exceptions, inquiries, reports+CSV, audit, account | Matches the permission matrix | ✅ | Add "Cancel open ticket with reason" and "Record customer decision on estimate" (manager powers in 1.6.20) |
| — | Missing: **delete unconverted inquiries** (recent feature, [Inquiry.php:236](../app/Models/Inquiry.php#L236)) | ➕ | Optional |

## Figure 7 — Inventory Staff flowchart
| Element | Implementation | Status | Correction |
|---|---|---|---|
| "Scan Code 128 Barcode (**USB**)" | Table 3 lists a **Bluetooth** scanner | ⚠️ | "(keyboard-mode scanner)" |
| "→ receive stock-in, return, mark damaged, or adjust qty" | Scan is a lookup; the user then chooses `in`/`manual_in`/`out`/`damaged`/`returned`/`adjustment` ([InventoryController.php:263](../app/Http/Controllers/InventoryController.php#L263)) | ⚠️ | Show "Scan → part found → choose movement → enter qty". Add "stock-out" |
| Suppliers and purchases auto-update cost, markup, price | Matches ([InventoryService.php:171](../app/Services/InventoryService.php#L171)) | ✅ | — |
| Physical count: start → enter qty → finalize | Matches (there is also a **save draft** step) | ✅ | — |
| Low-stock alerts, reorder flag, ledger | Matches | ✅ | — |

## Figure 8 — Context diagram
| Element | Implementation | Status | Correction |
|---|---|---|---|
| Process label "…(with Code 128 Barcode)" vs the title "…with QR Code Tracking" | Both exist, but the label hides the QR feature | ⚠️ | "…with QR Repair Tracking and Code 128 Parts Barcodes" |
| Customer ↔ system flows | Missing: **review/rating**, **inquiry attachments**, **OTP request** (OTP is shown only on the SMTP flow) | ⚠️ | Add them to the Customer flow labels |
| Cashier outputs "warranty cards" | No "warranty card" document exists in code; the warranty shows on receipts and the tracking page | ⚠️ | "warranty details" |
| Technician ↔ system | Missing inquiry replies (default permission) | ⚠️ | Optional |
| External entities | Correct: SMTP is the only external service. No payment gateway or SMS | ✅ | — |

## Figure 9 — Level-1 Data Flow Diagram
| Element | Implementation | Status | Correction |
|---|---|---|---|
| 8 processes: 1.0 Admin, 2.0 Monitoring, 3.0 Parts/Supplier, 4.0 Payment/Release, 5.0 Registration, 6.0 Diagnosis, 7.0 Estimation, 8.0 Repair status | Exist | ✅ | — |
| — | **Missing process: Inquiry Management** (submission, OTP, threaded replies, conversion). This is Objective 1 | ❌ | Add "Inquiry Management" with data store "D8 Inquiries & Messages" |
| — | **Missing process: Warranty Claim Processing** (register → inspect → manager decision → repair → QC → release/convert). Only "activated warranty" flows from 4.0 | ❌ | Add "Warranty Claim Processing" linked to D6 |
| — | Missing: customer reviews and customer messages | ⚠️ | Add flows to D2 or a new store |
| D5 "Invoices & **Revenues**", flow "Paid invoices & **daily revenues**" | No revenue table (`monthly_revenues` dropped); revenue is **computed from invoices** | ⚠️ | "D5 Invoices & Payments" |
| D6 "Warranties & Audit Records" | Unrelated data grouped together | ⚠️ | Split into "Warranties & Claims" and "Audit Logs & Notifications" |
| D7 "Users & Backups" | Settings and role permissions are not shown | ⚠️ | "Users, Permissions, Settings & Backups" |
| 3.0 ↔ 8.0 stock deduction ("Deducted repair parts" to D4) | Matches (part use → `used` movement) | ✅ | — |
| "Ready-for-pickup notice" 8.0 → 4.0 | Matches the eligibility rule | ✅ | — |

## Figure 10 — ERD Part A (core operations)
**Tables shown and confirmed:** customers, devices, repair_orders, users, repair_assignments, repair_tickets, device_repair_histories, repair_quotations, repair_ticket_parts, repair_ticket_logs, repair_ticket_photos, customer_messages, invoices, invoice_items, warranties, warranty_claims. ✅

**Missing tables** (exist in the migrations, see [01 §4](01-SYSTEM-FEATURES.md#4-database-as-built-by-the-migrations)):

| Missing table | Purpose | Relationship to add |
|---|---|---|
| `repair_order_payments` | One counter payment, possibly covering several devices | repair_orders 1–N payments; invoices N–1 payment (`repair_order_payment_id`) |
| `repair_order_releases` | Order-level handover record | repair_orders 1–N releases; repair_tickets N–1 release (`repair_order_release_id`) |
| `repair_ticket_devices` | Devices attached to a job ticket | repair_tickets 1–N; devices 1–N |
| `customer_addresses` | Multiple labelled addresses per customer | customers 1–N |
| `warranty_claim_logs` | Claim activity history | warranty_claims 1–N |
| `warranty_claim_parts` | Parts used in warranty repairs (deducts stock) | warranty_claims 1–N; parts 1–N |
| `customer_reviews`, `review_images` | Ratings and reviews with photos | repair_tickets 1–1 review (unique), customers 1–N reviews; reviews 1–N images |
| `psgc_regions`, `psgc_provinces`, `psgc_cities_municipalities`, `psgc_barangays` | Address reference data | customers N–1 each (the FKs are shown on customers but the tables are not) |

**Column-level gaps** (spot-checked, not exhaustive):

| Table | Missing in ERD | Evidence (migration) |
|---|---|---|
| repair_tickets | `approved_quotation_id`, `approved_quotation_version`, `decision_method`, `cancellation_reason`, `cancelled_by_user_id`, `signature_name`, `signature_svg_path`, `inspection_results`, `repair_order_release_id`, `deleted_at` | `2026_11_07_*`, `2026_11_23_*`, `2026_11_25_*`, `2026_12_03_000002_*`, `2026_12_05_000002_*`, `2026_12_06_001257_*` |
| repair_orders | `device_receipt` (shown: `intake_receipt`, `intake_key` ✅) | `2026_12_03_000003_*` |
| invoices | `repair_order_payment_id`, `payment_reference`, `change_given`, `paid_device_label` | `2026_12_03_000002_*` |
| warranty_claims | manager-decision, inspection and QC fields (`manager_decision`, `is_expired_exception`, `inspection_findings`, `qc_passed`, `identity_verified`, `converted_repair_order_id`) | `2026_12_05_000001_upgrade_warranty_claims_workflow` |
| customers | `mobile_normalized`, `street_address`, `address_needs_review`, `deleted_at` | `2026_12_02_000003_*`, `2026_12_05_000002_*` |
| repair_quotations | `decision_method`, `decision_notes`, `revision_reason` | `2026_11_23_*`, `2026_11_25_*` |

Recommendation: regenerate the ERD from the live schema (for example, export it from MySQL Workbench or phpMyAdmin Designer after running `php artisan migrate`) instead of maintaining it by hand.

## Figure 11 — ERD Part B (supporting modules)
| Element | Implementation | Status | Correction |
|---|---|---|---|
| `monthly_revenues` | **Dropped** (`2026_12_12_173448_drop_monthly_revenues_table`) | ❌ | Remove |
| — | Missing: `services` (landing-page catalogue: price range, turnaround, popular, active) | ❌ | Add as a stand-alone table |
| — | `gallery_posts` exists in the migrations but is **unused** (no model or reference) | ⚠️ | Leave it out of the ERD. A follow-up migration could drop it (code change, outside this audit) |
| inquiries | Missing `requested_service`, address fields, `deleted_at` | ⚠️ | Add |
| parts, stock_movements, stock_counts, stock_count_items, part_price_histories, suppliers, supplier_purchases, system_notifications, notification_reads, audit_logs, database_backups, shop_settings, role_permissions | Present and broadly consistent | ✅ | — |
| stock_movements `warranty_claim_id (Part A)` | Correct, but warranty_claim_parts (the source of those movements) is missing from Part A | ⚠️ | Add warranty_claim_parts |

## Figure 12 — Use case diagram
| Element | Implementation | Status | Correction |
|---|---|---|---|
| Customer: inquiry + OTP chat, track by reference/QR, approve/decline (extend), messages + rating | Matches | ✅ | Track → approve is drawn as «extend» in the right direction |
| — | Customer: missing "Upload inquiry photo" and "Write review with photos" | ⚠️ | Add, or fold them into the existing use cases |
| Technician: register, diagnose, estimate, claim+repair+parts («include» deduct stock), status+QC | Matches | ✅ | — |
| — | Technician: missing **warranty inspection/repair/QC** and **reply to inquiries** | ⚠️ | Add |
| Cashier: payment + receipt «include» sign-in and verify-ready; release (optional signature) «include» activate warranty; warranty claims | Matches | ✅ | Add "Reply to inquiries" and "Convert rejected claim to paid order" |
| Shop Manager: assign/workload, monitor repairs/inquiries/reviews, warranty exceptions, reports+CSV | Matches | ✅ | Add "Cancel ticket", "Record customer decision", "Review audit trail" (Admin and Manager both have it) |
| Admin: users/RBAC, audit+notifications, backups, shop/services/SMTP settings | Matches | ✅ | — |
| «include» from "Register Customer & Device" to "Sign In" only (other staff use cases do not include sign-in) | Inconsistent use of «include» | ⚠️ | Either drop sign-in includes (common practice: authentication is a precondition) or apply them uniformly |
| Text (4.2.5) describes includes such as "issuing and emailing the receipt is part of recording a payment" and extends such as "upload device photos", "record spare parts used", "export CSV" | **These relationships are not drawn in Figure 12** | ❌ | Make the text and the diagram match: redraw or rewrite |

## Figure 13 — Gantt chart
| Element | Issue | Status | Correction |
|---|---|---|---|
| "QR scanner integration and configuration", "Handheld QR scanner testing" | The scanner reads **Code 128 barcodes** | ❌ | "Barcode scanner …" |
| "Local server deployment / setup" (August W4) + text "on the shop's server" | Contradicts "not deployed" (1.5.2, 3.8.5) | ❌ | "Local development environment setup" |
| "Post-defense revisions and retesting" (December W1–W2) | Text says pre-defense revisions after the Nov 30 demo | ⚠️ | Align with the text |
| Sprint dates | ❓ Not verifiable from git (history gap from 2026-08-24 to 2026-12-03) | ❓ | — |
