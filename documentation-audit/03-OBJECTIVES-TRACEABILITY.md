# 03 — Research Objectives Traceability

This file traces each problem in 1.2.2 to its objective in 1.3.2, to the implemented features, to automated test evidence, and to the literature that supports it.
Test classes are under `tests/Feature/`. All of them passed in the 2026-12-13 run (311 tests, 2 skipped). Each class was matched to a feature by grepping for the route or class it exercises; the individual assertions were not reviewed.

## Summary

| Problem → Objective | Implementation | Test evidence | Literature support (as written) | Overall |
|---|---|---|---|---|
| SOP 1.2.2.1 → Obj 1.3.2.1 Inquiry | Fully implemented | Strong | Weak (no inquiry or communication study except Chennamsetty, who is not in References) | ✅ implemented / ⚠️ RRL |
| SOP 1.2.2.2 → Obj 1.3.2.2 Repair management and tracking | Fully implemented | Strong | Moderate (Lanuzo, Umar, Dhonni; Lanuzo is not in References) | ✅ / ⚠️ RRL |
| SOP 1.2.2.3 → Obj 1.3.2.3 Inventory and barcode | Fully implemented (PO and receiving out of scope, as stated) | Strong | Mismatch: QR studies used for a barcode feature | ✅ / ❌ RRL |
| SOP 1.2.2.4 → Obj 1.3.2.4 Transactions and warranty | Fully implemented; signature optional; warranty days configurable | Strong | None for warranty or payment (Liliana is listed but uncited) | ⚠️ |
| SOP 1.2.2.5 → Obj 1.3.2.5 RBAC, dashboards, reports, audit, notifications, backup | Fully implemented | Strong | Dewi only; RBAC studies listed but uncited | ✅ / ⚠️ RRL |

The problem → objective → feature chain is **logically complete**: every problem has an objective and every objective is implemented. The weak link is **Chapter II**, which does not cite (or wrongly cites) literature for barcode inventory, warranty and RBAC, while uncited references on those topics sit in the reference list.

---

## Objective 1.3.2.1 — Inquiry module

| Requirement in objective | Implemented feature | Code evidence | Test evidence | Status |
|---|---|---|---|---|
| Record customer inquiries submitted through the public website | Public inquiry form, rate-limited, optional photo | `InquiryController::store`, route `portal.inquiries.store` | `InquiryManagementSystemTest`, `LandingPageCms*` | ✅ |
| Staff reply in a conversation thread | Staff inbox, threaded replies with attachments, polling, typing indicator, read states | `InquiryController::staffReply`, `InquiryService` | `InquiryManagementSystemTest` | ✅ |
| Customer can continue the conversation | OTP by email or private link | [InquiryController.php:121](../app/Http/Controllers/InquiryController.php#L121) | `InquiryManagementSystemTest` | ✅ (exceeds the objective) |
| Convert to a repair record using existing customer details | Conversion to intake; matches an existing customer by contact details | [InquiryController.php:532](../app/Http/Controllers/InquiryController.php#L532) | `InquiryIntakeCustomerResolutionTest` | ✅ |

## Objective 1.3.2.2 — Repair management module

| Requirement | Implemented feature | Code evidence | Test evidence | Status |
|---|---|---|---|---|
| Customer and device intake | Intake with PSGC address, multi-device repair order, intake receipt with QR | [RepairTicketService.php:83](../app/Services/RepairTicketService.php#L83) | `MultiDeviceRepairOrderTest`, `PhilippineAddressAutocompleteTest` | ✅ |
| Diagnosis with plain-language explanation | Diagnosis fields incl. customer explanation | `RepairTicket::DIAGNOSIS_FIELDS` | `CompleteRepairWorkflowRestructureTest` | ✅ |
| Itemised estimates for customer approval | Versioned quotations, parts from inventory, revision reason required | [RepairTicketService.php:451](../app/Services/RepairTicketService.php#L451) | `RepairShopWorkflowTest` | ✅ |
| Technician assignment | Claim or assignment after approval, reason for transfer | [RepairTicketService.php:826](../app/Services/RepairTicketService.php#L826) | `RoleAccessFlowTest`, `BusinessWorkflowSecurityTest` | ✅ |
| Repair status | 14 statuses, enforced transitions | [RepairTicket.php:171](../app/Models/RepairTicket.php#L171) | `Unit/RepairOrderStatusTest`, `CustomerTrackingTimelineTest` | ✅ |
| Customer tracks each device by reference number | `/track` by repair-order reference (REP-…) or QR; each device shown separately | [CustomerPortalService.php:23](../app/Services/CustomerPortalService.php#L23) | `CustomerTrackingTimelineTest` | ✅ (reference = order reference, not job number) |
| Email updates | Status, order update, ready-for-pickup emails | `HandleRepairStatusUpdated`, `RepairOrderUpdateMail` | `EmailTemplatesCleanupTest` | ✅ |

## Objective 1.3.2.3 — Spare parts inventory module

| Requirement | Implemented feature | Code evidence | Test evidence | Status |
|---|---|---|---|---|
| Print barcode labels | Code 128B SVG labels | [BarcodeService.php:31](../app/Services/BarcodeService.php#L31) | `InventoryScannerAndCatalogTest` | ✅ |
| Identify parts through a handheld scanner | Keyboard-wedge scan; lookup only | [InventoryController.php:191](../app/Http/Controllers/InventoryController.php#L191) | `InventoryScannerAndCatalogTest` | ✅ |
| Stock-in, stock-out, damaged, repair-related movements | 8 movement types with before/after balance | [InventoryController.php:263](../app/Http/Controllers/InventoryController.php#L263) | `InventoryExpertModuleTest` | ✅ |
| Physical stock counts | Draft → save → finalize, variance movements | [StockCountService.php:140](../app/Services/StockCountService.php#L140) | `InventoryExpertModuleTest` | ✅ |
| Alert when a part reaches its reorder level | Low-stock event → notification + email | `HandleLowStockDetected` | `SystemAuditEndToEndTest` | ✅ |

## Objective 1.3.2.4 — Transaction module

| Requirement | Implemented feature | Code evidence | Test evidence | Status |
|---|---|---|---|---|
| Invoices from approved estimates | Invoice synced to the approved quotation; the cashier cannot change the price | `InvoicePaymentService::syncInvoiceForTicket` | `InvoiceHistoryListTest`, `RepairShopWorkflowTest` | ✅ |
| Cash, GCash, bank transfer entered by the cashier | Methods validated; full payment only; change computed | [InvoicePaymentService.php:22](../app/Services/InvoicePaymentService.php#L22) | `RepairShopWorkflowTest` | ✅ (full payment only: undocumented) |
| Issue receipts | Printable and emailed receipts; order-level receipts | `PaymentReceiptMail`, `RepairOrderController::paymentReceipt` | `EmailTemplatesCleanupTest` | ✅ |
| Document device release | Identity confirmation required; recipient name; **signature optional** | [InvoiceController.php:240](../app/Http/Controllers/InvoiceController.php#L240) | `RepairShopWorkflowTest` | ⚠️ signature is optional, but 1.5.1 implies it is required |
| Seven-day warranty with claim process | Auto-created on release, default 7 days (configurable); full claim lifecycle; conversion to paid order | [WarrantyService.php](../app/Services/WarrantyService.php) | `WarrantyClaimWorkflowTest` | ✅ (duration is configurable) |

## Objective 1.3.2.5 — Administration

| Requirement | Implemented feature | Code evidence | Test evidence | Status |
|---|---|---|---|---|
| Role-based access for 5 roles | Module matrix + policies; admin can toggle | [RolePermission.php:11](../app/Models/RolePermission.php#L11), `app/Policies` | `RoleAccessFlowTest`, `StaffWorkflowNavigationTest` | ✅ |
| Dashboards | Role-specific dashboard sections | `DashboardController::index` | `DashboardClosedRepairsTest` | ✅ |
| Reports | 13 tabs + CSV | [ReportAnalyticsService.php:26](../app/Services/ReportAnalyticsService.php#L26) | `RepairShopWorkflowTest`, `InventoryExpertModuleTest` (report routes) | ✅ |
| Audit trail | Audit log, login/logout/failed-login listeners, CSV export | `AuditService`, `AdminController::audit/exportAudit` | `AuditTrailTest` | ✅ |
| Notifications | In-system + email | `app/Listeners` | `SystemAuditEndToEndTest` | ✅ |
| Database backup | Local/off-site (email), restore with safety backup, daily schedule | [BackupService.php](../app/Services/BackupService.php) | `RepairShopWorkflowTest`, `MysqlBackupRestoreTest` (skipped without MySQL) | ✅ (MySQL restore not covered by the default test run) |

---

## Implemented features not traced to any objective (scope additions)

These are implemented and working but have no objective. They are acceptable as supporting features; list them in the Scope (1.5.1) so they do not look like undocumented scope creep.

| Feature | Evidence | Suggested placement |
|---|---|---|
| Landing-page content management (services catalogue, hours, maps, social links, warranty/payment text) | [AdminController.php:674](../app/Http/Controllers/AdminController.php#L674), [:935](../app/Http/Controllers/AdminController.php#L935) | Obj 1.3.2.1 (public website) or 1.3.2.5 |
| Customer ratings and reviews with photos, moderation, public reviews page | `CustomerReviewController`, `review_images` | Obj 1.3.2.2 (customer portal) |
| Multi-device order payment and release receipts | [InvoicePaymentService.php:350](../app/Services/InvoicePaymentService.php#L350) | Obj 1.3.2.4 |
| Forgot-password email reset | [AuthController.php:89](../app/Http/Controllers/AuthController.php#L89) | Obj 1.3.2.5 |
| Global search | [GlobalSearchController.php:23](../app/Http/Controllers/GlobalSearchController.php#L23) | Obj 1.3.2.5 |
| Staff scan box opens repair orders and job tickets | [DashboardController.php:455](../app/Http/Controllers/DashboardController.php#L455) | Obj 1.3.2.2 |
| PSGC address import and autocomplete | `ImportPsgcAddresses`, `AddressLookupController` | Obj 1.3.2.2 (already in Scope) |

## Approved requirements with missing implementation

None found. Every requirement stated in 1.3.2 is implemented. Two documented details differ from the build and must be decided: either the document changes or the code does.

| Documented requirement | Gap | Decision needed |
|---|---|---|
| Release documented with the recipient's **signature** (1.5.1) | Signature is optional; order-level release has no signature field | Change the text to "optional signature", **or** make the signature required (code change, outside this audit) |
| Own-password change "rotates the remember token, signs out other sessions, regenerates the session" (4.5.4) | Not implemented for self-service changes | Change the text, **or** add `signOutEverywhere()` plus session regeneration to `AccountController::updatePassword` (code change, outside this audit) |
