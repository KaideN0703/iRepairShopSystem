# 01 — Verified System Features (RepairLink / iRepairLink)

**Audit date:** 2026-12-13 · **Branch audited:** `landing-page-polish` (working tree, including 5 uncommitted files under backup/admin)
**Method:** routes → policies → services → models/migrations → tests. Every row below was confirmed in source code; nothing is inferred from the manuscript.

Status legend used across all audit files:

| Mark | Meaning |
|---|---|
| ✅ | Consistent: documentation matches implementation |
| ⚠️ | Partially consistent: the claim is mostly true but wrong in a detail |
| ❌ | Inconsistent: documentation contradicts implementation |
| ➕ | Implemented but not documented (or barely mentioned) |
| ⛔ | Documented but not implemented |
| ❓ | Not verifiable from the code (interviews, dates, manual tests, hardware) |

---

## 1. Technology stack (verified)

| Item | Actual | Evidence |
|---|---|---|
| PHP requirement | `^8.4.1` (runtime used here: PHP 8.4.1) | `composer.json` → `require.php` |
| Laravel | `^13.17` declared; **13.46.0 installed** | `composer.lock`, `php artisan --version` |
| Tailwind CSS | 4.3.5 | `package-lock.json` |
| Alpine.js | 3.17.5 | `package-lock.json` |
| Vite | 8.3.6 (laravel-vite-plugin ^3.1) | `package-lock.json` |
| Node engine required by Vite 8 | `^20.19.0 \|\| >=22.12.0` | `node_modules/vite/package.json` |
| Default DB | MySQL (`env('DB_CONNECTION','mysql')`). **No automatic SQLite fallback any more** | [config/database.php:20](../config/database.php#L20) |
| Tests | PHPUnit 12, in-memory SQLite, array mailer | `phpunit.xml` |
| Mail | Synchronous `Mail::to()->send()`; SMTP / log / sendmail selectable in Settings | [EmailService.php](../app/Services/EmailService.php), [AdminController.php:674](../app/Http/Controllers/AdminController.php#L674) |
| Scheduler | `backup:offsite` daily at configurable time (default 02:00) | [routes/console.php:50](../routes/console.php#L50) |

## 2. User roles and default permissions (verified)

Five staff roles: [User.php:32](../app/Models/User.php#L32). Customers have **no accounts**: they use public pages that check a reference number, a verification code or a private link.

Default module matrix ([RolePermission.php:11](../app/Models/RolePermission.php#L11)). Admin can toggle cells ([AdminController.php:333](../app/Http/Controllers/AdminController.php#L333)). Exceptions: *Dashboard* is always on, *Users and roles* is admin-only, and the Administrator row is locked.

| Module | Admin | Shop Manager | Technician | Inventory Staff | Cashier |
|---|:-:|:-:|:-:|:-:|:-:|
| Dashboard | ✔ | ✔ | ✔ | ✔ | ✔ |
| Inquiries | ✔ | ✔ | ✔ | — | ✔ |
| Customers | ✔ | ✔ (view only) | ✔ | — | — |
| Repairs | ✔ | ✔ (view, assign, cancel) | ✔ | — | — |
| Parts inventory | ✔ | ✔ (view only) | ✔ (view only) | ✔ | — |
| Suppliers | ✔ | ✔ (view only) | — | ✔ | — |
| Job orders and invoices | ✔ | ✔ (view only) | — | — | ✔ |
| Warranty | ✔ | ✔ (exception decisions) | ✔ (inspect/repair) | — | ✔ |
| Technicians | ✔ | ✔ | — | — | — |
| Reports | ✔ | ✔ | — | — | — |
| Services | ✔ | — | — | — | — |
| Customer reviews | ✔ | ✔ | — | — | — |
| Users and roles | ✔ (locked) | — | — | — | — |
| Audit trail | ✔ | ✔ | — | — | — |
| Backup and restore | ✔ | — | — | — | — |
| Settings | ✔ | — | — | — | — |

The policies add finer rules on top of the module grants:

- **Create customer / intake:** Technician or Admin only ([CustomerPolicy.php](../app/Policies/CustomerPolicy.php), [RepairTicketPolicy.php](../app/Policies/RepairTicketPolicy.php) `create`).
- **Diagnose / quote:** before approval, any technician on an unassigned device; after approval, only the assigned technician or the Admin ([RepairTicketPolicy.php:56](../app/Policies/RepairTicketPolicy.php#L56)).
- **Record customer decision on estimate:** Manager, Admin, or a technician who can update the ticket ([RepairTicketPolicy.php:83](../app/Policies/RepairTicketPolicy.php#L83)).
- **Perform repair / consume parts:** assigned technician or Admin only ([RepairTicketPolicy.php:100](../app/Policies/RepairTicketPolicy.php#L100)).
- **Claim:** technician, only when the device is in *Awaiting Technician Assignment* with an approved estimate ([RepairTicketPolicy.php:118](../app/Policies/RepairTicketPolicy.php#L118)).
- **Assign / reassign / cancel:** Manager or Admin. A reassignment requires a reason ([RepairTicketService.php:826](../app/Services/RepairTicketService.php#L826)).
- **Change stock / edit parts / record purchases:** Inventory Staff or Admin ([PartPolicy.php](../app/Policies/PartPolicy.php), [SupplierController.php](../app/Http/Controllers/SupplierController.php)).
- **Record payment / release device:** Cashier or Admin ([InvoicePolicy.php](../app/Policies/InvoicePolicy.php)). **Edit invoice items:** Admin only, and only when the invoice is unpaid and has no approved quotation.
- **Warranty:** Cashier or Admin registers, releases and converts claims. Technician or Admin inspects and repairs. Manager or Admin decides exceptions ([WarrantyPolicy.php](../app/Policies/WarrantyPolicy.php)).
- **Delete inquiry:** Admin or Manager, only if the inquiry has not been converted ([Inquiry.php:236](../app/Models/Inquiry.php#L236)).
- **Deactivated users** are signed out on their next request ([EnsureUserIsActive.php](../app/Http/Middleware/EnsureUserIsActive.php)).

## 3. Feature inventory by module

### 3.1 Public website and landing page management
| Feature | Evidence |
|---|---|
| Landing page (`/`) shows active services, published reviews with rating summary, shop addresses, map, hours, FAQ, inquiry form, tracking box | [routes/web.php](../routes/web.php) (`home`), `resources/views/welcome.blade.php` |
| **Landing content is managed by staff**: Services catalogue (name, category, description, price range, turnaround, popular flag, active flag) | [AdminController.php:935](../app/Http/Controllers/AdminController.php#L935) |
| Shop profile used on the landing page: name, tagline, branch, multiple addresses, landmark, phones, email, business hours schedule, warranty text, payment-methods text, Google Maps embed/directions, Facebook and Messenger links | [AdminController.php:674](../app/Http/Controllers/AdminController.php#L674) |
| Public reviews page `/customer-reviews`; staff moderation of reviews (publish/hide) | [CustomerReviewController.php:235](../app/Http/Controllers/CustomerReviewController.php#L235) |
| Light/dark theme toggle on landing and staff UI | `welcome.blade.php` (`lp-theme-toggle`) |

### 3.2 Inquiry module
| Feature | Evidence |
|---|---|
| Public inquiry submission with customer details, address, device, issue category, requested service, optional photo attachment | `InquiryController::store`, migrations `2026_11_26_164000`, `2026_12_06_164917`, `2026_12_12_170655` |
| Private attachment storage (local disk, served through an access check) | [InquiryService.php:477](../app/Services/InquiryService.php#L477) |
| Customer reopens a conversation with an emailed one-time code (OTP) or a private tokenised link | [InquiryController.php:121](../app/Http/Controllers/InquiryController.php#L121), routes `inquiry.track.*`, `inquiry.conversation` |
| Two-way threaded chat with polling and typing indicator, read states, status history | routes `inquiries.poll/typing`, models `InquiryReadState`, `InquiryStatusHistory` |
| Staff inbox, status updates, conversion to repair intake (re-uses an existing customer when found) | [InquiryController.php:532](../app/Http/Controllers/InquiryController.php#L532), `RepairTicketController::storeInquiryIntake`, test `InquiryIntakeCustomerResolutionTest` |
| Emails: inquiry submitted, staff reply, OTP, inquiry converted | `app/Mail/Inquiry*Mail.php` |

### 3.3 Repair management
| Feature | Evidence |
|---|---|
| Customer registration with PSGC Philippine address (region → province → city/municipality → barangay), multiple labelled addresses, duplicate mobile/email checks | [RepairTicketService.php:83](../app/Services/RepairTicketService.php#L83), `PhilippineAddressService`, `customer_addresses` |
| **Multi-device repair order:** one `repair_orders` record with one tracking reference (`REP-YYYY-…`) and one job ticket per device | migrations `2026_12_03_*`, `MultiDeviceRepairOrderTest` |
| Intake receipt with QR code that links to the tracking page | [QrCodeService.php:12](../app/Services/QrCodeService.php#L12), `RepairOrderController::receipt` |
| Intake inspection checklist, condition notes, previous-repair history, device photos (private storage) | `RepairTicket::INSPECTION_OPTIONS`, `device_repair_histories`, `repair_ticket_photos` |
| Diagnosis with plain-language explanation | `RepairTicket::DIAGNOSIS_FIELDS` |
| Versioned itemised quotations (parts picked from inventory at current selling price, labour, fees). A revision requires a reason | [RepairTicketService.php:451](../app/Services/RepairTicketService.php#L451) |
| Customer decision through the portal, or staff-assisted decision | [RepairTicketService.php:642](../app/Services/RepairTicketService.php#L642) |
| Assignment **after approval**: technician claims, or Manager/Admin assigns; a transfer needs a reason; one active assignment at a time | [RepairTicketService.php:848](../app/Services/RepairTicketService.php#L848) |
| 14 controlled internal statuses with an enforced transition map | [RepairTicket.php:106](../app/Models/RepairTicket.php#L106), [:171](../app/Models/RepairTicket.php#L171) |
| Parts used (only items on the approved estimate, only while the repair is in progress), damaged-part reporting, part removal with return to stock | [RepairTicketService.php:1480](../app/Services/RepairTicketService.php#L1480), [:1594](../app/Services/RepairTicketService.php#L1594) |
| Notes, staff ↔ customer messages, resend email, cancellation with a reason (Manager/Admin) | [RepairTicketService.php:1302](../app/Services/RepairTicketService.php#L1302) |

### 3.4 Customer portal (`/track`)
| Feature | Evidence |
|---|---|
| Lookup by repair-order reference (`REP-…`) or by scanning the intake QR. `JOB-…` job numbers are **rejected** | [CustomerPortalService.php:23](../app/Services/CustomerPortalService.php#L23) |
| Legacy-format references require phone verification. New random references open directly | [CustomerPortalService.php:56](../app/Services/CustomerPortalService.php#L56) |
| 8-stage customer timeline: Received → Diagnosing → Waiting for Parts → Under Repair → Testing → Ready for Pickup → Completed → Released | [RepairTicket.php:148](../app/Models/RepairTicket.php#L148) |
| Approve or decline the estimate, view photos, two-way messages with photo attachment, payment summary | `CustomerPortalController` |
| Rating and review with images after the repair; the customer can edit it | [CustomerReviewController.php:65](../app/Http/Controllers/CustomerReviewController.php#L65), `review_images` |
| Rate limits on every public endpoint | [routes/web.php](../routes/web.php) (`throttle:*`) |

### 3.5 Spare parts inventory and barcode
| Feature | Evidence |
|---|---|
| Parts catalogue: code, barcode, category, compatible model, bin location, supplier, cost, markup, selling price, reorder level, soft delete | `parts` migrations, [InventoryService.php](../app/Services/InventoryService.php) |
| **Code 128B** SVG barcode generation and label printing | [BarcodeService.php:31](../app/Services/BarcodeService.php#L31), `staff/parts.blade.php` |
| Keyboard-wedge scanner lookup. **A lookup never changes stock** (`mode` must be `lookup`) | [InventoryController.php:191](../app/Http/Controllers/InventoryController.php#L191) |
| Stock movement types: `in` (supplier), `manual_in`, `out`, `damaged`, `returned`, `adjustment`, plus `used` (repair) and `stock_count` | [InventoryController.php:263](../app/Http/Controllers/InventoryController.php#L263), `StockMovement` |
| Row-locked stock changes with balance-before and balance-after | `InventoryService::adjustStock` |
| Supplier purchases (receipt reference, duplicate-delivery guard) increase stock and update cost and price | [InventoryService.php:171](../app/Services/InventoryService.php#L171) |
| Default markup 10%, price history kept on every change | [ShopSetting.php:171](../app/Models/ShopSetting.php#L171), `part_price_histories` |
| Physical stock counts (draft → save → finalize). Variance is measured against the **snapshot taken at count time** | [StockCountService.php:140](../app/Services/StockCountService.php#L140) |
| Reorder request flag (no purchase orders) | [InventoryService.php:366](../app/Services/InventoryService.php#L366) |
| Low-stock event → in-system notification and email | `HandleLowStockDetected` |
| No camera scanning anywhere in the code (no getUserMedia / BarcodeDetector) | grep result: none |
| ➕ Staff dashboard "scan" box also opens repair orders (`REP-…`) and job tickets (`JOB-…`/`RS-…`), so staff can scan the intake QR or a job label | [DashboardController.php:455](../app/Http/Controllers/DashboardController.php#L455) |

### 3.6 Transactions: invoice, payment, release
| Feature | Evidence |
|---|---|
| Invoice synced from the approved quotation. The cashier cannot change the price | `InvoicePaymentService::syncInvoiceForTicket` |
| Payment methods: Cash, GCash, Bank transfer | [InvoicePaymentService.php:22](../app/Services/InvoicePaymentService.php#L22) |
| **Full payment only.** Cash may exceed the total (change is computed); electronic payments must match exactly; duplicate references are refused | [InvoicePaymentService.php:301](../app/Services/InvoicePaymentService.php#L301), [:305](../app/Services/InvoicePaymentService.php#L305) |
| Payment allowed only when the job is Ready for Pickup, has an approved estimate and is unpaid | `RepairTicket::isEligibleForPayment` |
| ➕ **Order-level payment:** one payment can cover several devices on a repair order, with its own receipt | [InvoicePaymentService.php:350](../app/Services/InvoicePaymentService.php#L350), `repair_order_payments` |
| Printable receipts; receipt emailed automatically on payment and on demand | `PaymentReceiptMail`, `InvoiceController::emailReceipt` |
| Release: **identity confirmation is required; the signature is optional**. The order-level release takes a recipient name only, with no signature pad | [InvoiceController.php:240](../app/Http/Controllers/InvoiceController.php#L240), [RepairOrderController.php:114](../app/Http/Controllers/RepairOrderController.php#L114) |
| ➕ Order-level release receipt, returned accessories record | [InvoicePaymentService.php:421](../app/Services/InvoicePaymentService.php#L421), `repair_order_releases` |

### 3.7 Warranty
| Feature | Evidence |
|---|---|
| Warranty created automatically on release; default **7 days**, configurable 1–730 days in Settings; covers parts used or "Repair labor and service" | [Warranty.php:14](../app/Models/Warranty.php#L14), [WarrantyService.php:44](../app/Services/WarrantyService.php#L44) |
| Claim lifecycle: register (cashier) → inspection (technician) → manager decision for exceptions/expired → warranty repair with parts → quality check → release with identity, accessories and acknowledgement checks | [WarrantyService.php](../app/Services/WarrantyService.php), `warranty_claim_logs`, `warranty_claim_parts` |
| Rejected claim converted into a new paid repair order | [WarrantyService.php:712](../app/Services/WarrantyService.php#L712) |

### 3.8 Administration and monitoring
| Feature | Evidence |
|---|---|
| Role dashboards (one controller with role-specific sections) | `DashboardController::index` |
| 13 report tabs (Repairs, Technician performance, Inventory, Low-stock, Stock movements, Parts usage per repair, Best-selling parts, Damaged & returned, Inventory valuation, Cost & selling prices, Income, Customers, Analytics) with CSV export | [ReportAnalyticsService.php:26](../app/Services/ReportAnalyticsService.php#L26), [TeamReportController.php:158](../app/Http/Controllers/TeamReportController.php#L158) |
| Income is computed from paid invoices (the `monthly_revenues` table was **dropped**) | migration `2026_12_12_173448_drop_monthly_revenues_table` |
| Audit trail with filters and **CSV export**; login, logout and failed-login listeners | [AdminController.php:395](../app/Http/Controllers/AdminController.php#L395), `app/Listeners/Record*Audit.php` |
| Notifications page, mark all read (per-user read tracking in `notification_reads`) | `AdminController::notifications` |
| Global search (staff) | [GlobalSearchController.php:23](../app/Http/Controllers/GlobalSearchController.php#L23) |
| Users: create, edit, deactivate. An admin password change or deactivation signs the user out everywhere | `AdminController::updateUser`, `User::signOutEverywhere` |
| Backups: manual local backup, download, restore (a safety backup is taken first and rolled back on failure), off-site backup **by email only** in the current working tree (the S3 option is being removed in uncommitted changes), scheduled daily, 30-day pruning | [BackupService.php:88](../app/Services/BackupService.php#L88), [:240](../app/Services/BackupService.php#L240), [:337](../app/Services/BackupService.php#L337) |
| Settings: shop profile, warranty days, default reorder level, default markup, notification channel (Email/None), in-system toggle, SMTP (encrypted password), test email | [AdminController.php:674](../app/Http/Controllers/AdminController.php#L674) |

### 3.9 Authentication and account
| Feature | Evidence |
|---|---|
| Staff sign-in at configurable path (default `/staff-portal`), active-account check, 5 failed attempts per email+IP → lockout | [AuthController.php:55](../app/Http/Controllers/AuthController.php#L55) |
| ➕ Forgot password / emailed reset link | [AuthController.php:89](../app/Http/Controllers/AuthController.php#L89), `ForgotPasswordTest` |
| Account page (read-only profile) and own-password change: current password required; new password min 8 with letters, mixed case and numbers; must differ from the current one | [AccountController.php:24](../app/Http/Controllers/AccountController.php#L24), [AppServiceProvider.php:29](../app/Providers/AppServiceProvider.php#L29) |
| Own-password change does **not** rotate the remember token, end other sessions or regenerate the session (only an admin reset does) | [AccountController.php:24](../app/Http/Controllers/AccountController.php#L24) |

## 4. Database (as built by the migrations)

55 application tables (excluding framework tables `cache*`, `jobs`, `job_batches`, `failed_jobs`, `sessions`, `password_reset_tokens`):

`users, customers, customer_addresses, devices, device_repair_histories, repair_orders, repair_order_payments, repair_order_releases, repair_tickets, repair_ticket_devices, repair_ticket_logs, repair_ticket_photos, repair_ticket_parts, repair_assignments, repair_quotations, invoices, invoice_items, warranties, warranty_claims, warranty_claim_logs, warranty_claim_parts, customer_messages, customer_reviews, review_images, inquiries, inquiry_messages, inquiry_message_attachments, inquiry_status_histories, inquiry_read_states, parts, part_price_histories, suppliers, supplier_purchases, stock_movements, stock_counts, stock_count_items, system_notifications, notification_reads, audit_logs, database_backups, shop_settings, role_permissions, services, gallery_posts (unused: no model or reference), psgc_regions, psgc_provinces, psgc_cities_municipalities, psgc_barangays, psgc_sync_logs`

`monthly_revenues` was created and later **dropped**.

## 5. Automated tests (run during this audit, 2026-12-13)

`vendor/bin/phpunit` on the working tree: **311 tests, 309 passed, 2 skipped, 3,677 assertions, 0 failures** (≈45 s). The 2 skips come from `MysqlBackupRestoreTest`, which needs a live MySQL `_testing` database. 41 feature test files and 2 unit test files.
